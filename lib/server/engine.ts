import "server-only";
import { createReadStream } from "node:fs";
import { Readable } from "node:stream";

// Two ways to run captures:
//  - "embedded" (default): the capture engine and worker run inside this Next.js app.
//    One Node.js process — works on Hostinger Web Apps, a VPS or a laptop.
//  - "remote": CAPTURE_API_URL + CAPTURE_API_KEY point at a separate capture server
//    (capture-service/src/server.mjs), e.g. a bigger VPS dedicated to Chromium.
export type EngineMode = "embedded" | "remote";

export function engineMode(): EngineMode {
  return process.env.CAPTURE_API_URL && process.env.CAPTURE_API_KEY ? "remote" : "embedded";
}

export const ROUTE_PATTERN = /^(health|diagnostics|diagnostics\/browser|projects|projects\/[a-f0-9-]{36}(?:\/(capture|cancel|retry|file|delete|rename))?)$/;

const noStore = { "Cache-Control": "no-store", "X-Content-Type-Options": "nosniff" };
export const json = (data: unknown, status = 200) => Response.json(data, { status, headers: noStore });

async function readJson(request: Request): Promise<Record<string, unknown>> {
  if (request.method !== "POST") return {};
  const text = await request.text();
  if (text.length > 65536) throw Object.assign(new Error("Request too large."), { status: 413 });
  if (!text) return {};
  try {
    return JSON.parse(text);
  } catch {
    throw Object.assign(new Error("Invalid JSON body."), { status: 400 });
  }
}

export async function embedded(request: Request, route: string): Promise<Response> {
  const { handle } = await import("@/capture-service/src/service.mjs");
  try {
    const result = await handle({
      method: request.method,
      route,
      query: new URL(request.url).searchParams,
      body: await readJson(request),
      mode: "embedded",
      previewUrl: (id, token) => `/preview/${id}/${token}/index.html`,
    });
    if (result.file) {
      const stream = Readable.toWeb(createReadStream(result.file.path)) as unknown as ReadableStream;
      return new Response(stream, {
        status: 200,
        headers: { ...noStore, "Content-Type": result.file.type, "Content-Length": String(result.file.size), "Content-Disposition": result.file.disposition, "Cache-Control": "private, no-store" },
      });
    }
    return json(result.json, result.status);
  } catch (e) {
    const err = e as Error & { status?: number };
    if (!err.status || err.status >= 500) console.error("[SiteMirror] API error:", err);
    return json({ error: err.message || "Something went wrong." }, err.status || 500);
  }
}

export async function remote(request: Request, route: string): Promise<Response> {
  const base = process.env.CAPTURE_API_URL!.replace(/\/+$/, "");
  const upstream = new URL(`${base}/api/${route}`);
  upstream.search = new URL(request.url).search;
  const controller = new AbortController();
  // Timeout only while waiting for headers — large ZIP downloads must be allowed to stream
  // (v1 aborted every response after 25 s, truncating big exports).
  const timer = setTimeout(() => controller.abort(), route === "diagnostics/browser" ? 120000 : 25000);
  try {
    const body = request.method === "POST" ? JSON.stringify(await readJson(request)) : undefined;
    const res = await fetch(upstream, {
      method: request.method,
      headers: { Authorization: `Bearer ${process.env.CAPTURE_API_KEY}`, "Content-Type": "application/json" },
      body,
      signal: controller.signal,
      redirect: "error",
      cache: "no-store",
    });
    clearTimeout(timer);
    const headers = new Headers(noStore);
    for (const key of ["Content-Type", "Content-Disposition", "Content-Length"]) {
      const value = res.headers.get(key);
      if (value) headers.set(key, value);
    }
    return new Response(res.body, { status: res.status, headers });
  } catch (e) {
    clearTimeout(timer);
    const err = e as Error & { status?: number };
    if (err.status) return json({ error: err.message }, err.status);
    return json({ error: "The capture server is unreachable. Saved jobs resume when it is back." }, 502);
  }
}
