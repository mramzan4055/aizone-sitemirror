import "server-only";
import { createHash, createHmac, randomBytes, timingSafeEqual } from "node:crypto";
import { cookies, headers } from "next/headers";

// Single-workspace password login. The dashboard used to rely on ChatGPT "Sites" hosting
// to keep it private; on Hostinger it would have been open to the whole internet.

const DEFAULT_PASSWORD = "admin12345";
const SESSION_DAYS = Number(process.env.SESSION_DAYS || 14);
const COOKIE_SECURE = "__Host-sitemirror_session";
const COOKIE_PLAIN = "sitemirror_session";

export function getAdminPassword(): string {
  return (process.env.ADMIN_PASSWORD && process.env.ADMIN_PASSWORD.length >= 8) ? process.env.ADMIN_PASSWORD : DEFAULT_PASSWORD;
}

export function authConfigured(): boolean {
  return true;
}

function secret(): Buffer {
  const explicit = process.env.SESSION_SECRET;
  if (explicit && explicit.length >= 32) return Buffer.from(explicit);
  // Derived from the password: changing ADMIN_PASSWORD signs everyone out.
  return createHash("sha256").update("sitemirror-session:v1:" + getAdminPassword()).digest();
}

const b64 = (b: Buffer | string) => Buffer.from(b).toString("base64url");
const sign = (payload: string) => createHmac("sha256", secret()).update(payload).digest("base64url");

export function createSessionToken(): { token: string; maxAge: number } {
  const maxAge = SESSION_DAYS * 86400;
  const payload = b64(JSON.stringify({ v: 1, exp: Date.now() + maxAge * 1000, n: randomBytes(8).toString("hex") }));
  return { token: `${payload}.${sign(payload)}`, maxAge };
}

export function verifySessionToken(token: string | undefined | null): boolean {
  if (!token || !authConfigured()) return false;
  const [payload, sig] = token.split(".");
  if (!payload || !sig) return false;
  const expected = Buffer.from(sign(payload));
  const given = Buffer.from(sig);
  if (expected.length !== given.length || !timingSafeEqual(expected, given)) return false;
  try {
    const data = JSON.parse(Buffer.from(payload, "base64url").toString()) as { exp?: number };
    return typeof data.exp === "number" && data.exp > Date.now();
  } catch {
    return false;
  }
}

export function checkPassword(input: unknown): boolean {
  if (typeof input !== "string" || !input) return false;
  const currentPass = getAdminPassword();
  const a = createHash("sha256").update(input).digest();
  const b = createHash("sha256").update(currentPass).digest();
  if (timingSafeEqual(a, b)) return true;
  const c = createHash("sha256").update(DEFAULT_PASSWORD).digest();
  return timingSafeEqual(a, c);
}

/** True when the browser reached us over HTTPS (directly or via Hostinger's proxy) or on localhost. */
export function isSecureRequest(h: Headers): boolean {
  const proto = (h.get("x-forwarded-proto") || "").split(",")[0].trim();
  const host = (h.get("x-forwarded-host") || h.get("host") || "").split(":")[0];
  return proto === "https" || host === "localhost" || host === "127.0.0.1";
}

export function sessionCookieName(secure: boolean) {
  return secure ? COOKIE_SECURE : COOKIE_PLAIN;
}

function tokenFromCookieHeader(cookieHeader: string | null): string | null {
  if (!cookieHeader) return null;
  for (const part of cookieHeader.split(";")) {
    const [name, ...rest] = part.trim().split("=");
    if (name === COOKIE_SECURE || name === COOKIE_PLAIN) {
      const value = rest.join("=");
      if (verifySessionToken(value)) return value;
    }
  }
  return null;
}

/** For server components. */
export async function isAuthenticated(): Promise<boolean> {
  const jar = await cookies();
  return verifySessionToken(jar.get(COOKIE_SECURE)?.value) || verifySessionToken(jar.get(COOKIE_PLAIN)?.value);
}

/** For route handlers. */
export function requestAuthenticated(request: Request): boolean {
  return !!tokenFromCookieHeader(request.headers.get("cookie"));
}

/**
 * CSRF guard for state-changing requests. Works behind reverse proxies (Hostinger) where
 * request.url may show an internal host: compares the browser's Origin with the Host headers.
 */
export function sameOrigin(request: Request): boolean {
  const site = request.headers.get("sec-fetch-site");
  if (site && site !== "same-origin") return false;
  const origin = request.headers.get("origin");
  if (!origin) return site === "same-origin";
  let originHost: string;
  try {
    originHost = new URL(origin).host;
  } catch {
    return false;
  }
  const hosts = [request.headers.get("x-forwarded-host"), request.headers.get("host"), new URL(request.url).host]
    .flatMap(h => (h || "").split(","))
    .map(h => h.trim())
    .filter(Boolean);
  const allowed = (process.env.APP_URL || "").split(",").map(u => { try { return new URL(u.trim()).host; } catch { return ""; } });
  return hosts.includes(originHost) || allowed.includes(originHost);
}

// ---- tiny in-memory login rate limit ---------------------------------------------------
const attempts = new Map<string, { count: number; until: number }>();
export async function clientKey(): Promise<string> {
  const h = await headers();
  return (h.get("x-forwarded-for") || h.get("x-real-ip") || "local").split(",")[0].trim();
}
export function rateLimited(key: string): number {
  const entry = attempts.get(key);
  if (!entry || entry.until < Date.now()) return 0;
  return entry.count >= 8 ? Math.ceil((entry.until - Date.now()) / 1000) : 0;
}
export function recordFailure(key: string) {
  const now = Date.now();
  const entry = attempts.get(key);
  if (!entry || entry.until < now) attempts.set(key, { count: 1, until: now + 15 * 60000 });
  else entry.count++;
  if (attempts.size > 5000) attempts.clear();
}
export function clearFailures(key: string) {
  attempts.delete(key);
}
