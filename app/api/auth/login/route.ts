import { NextResponse } from "next/server";
import { authConfigured, checkPassword, clientKey, clearFailures, createSessionToken, isSecureRequest, rateLimited, recordFailure, sameOrigin, sessionCookieName } from "@/lib/server/auth";

export const runtime = "nodejs";
export const dynamic = "force-dynamic";

export async function POST(request: Request) {
  if (!sameOrigin(request)) return NextResponse.json({ error: "Request blocked." }, { status: 403 });
  if (!authConfigured()) return NextResponse.json({ error: "Set ADMIN_PASSWORD (8+ characters) in your hosting environment variables, then restart the app." }, { status: 503 });
  const key = await clientKey();
  const wait = rateLimited(key);
  if (wait) return NextResponse.json({ error: `Too many attempts. Try again in ${Math.ceil(wait / 60)} minute${wait > 60 ? "s" : ""}.` }, { status: 429 });
  let password: unknown;
  try {
    password = ((await request.json()) as { password?: unknown }).password;
  } catch {
    password = undefined;
  }
  if (!checkPassword(password)) {
    recordFailure(key);
    return NextResponse.json({ error: "That password is not correct." }, { status: 401 });
  }
  clearFailures(key);
  const secure = isSecureRequest(request.headers);
  const { token, maxAge } = createSessionToken();
  const res = NextResponse.json({ ok: true });
  res.cookies.set(sessionCookieName(secure), token, { httpOnly: true, sameSite: "lax", secure, path: "/", maxAge });
  return res;
}
