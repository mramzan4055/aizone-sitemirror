import { createReadStream } from "node:fs";
import { Readable } from "node:stream";

export const runtime = "nodejs";
export const dynamic = "force-dynamic";

type Context = { params: Promise<{ path: string[] }> };

// Serves captured (untrusted) HTML for the in-app preview. Access is by the unguessable
// per-project token in the URL. `sandbox` in the CSP gives every document an opaque origin,
// so captured scripts can never read the dashboard's cookies or call its API.
// (No Cross-Origin-Resource-Policy header: requests from the sandboxed document come from an
// opaque origin, and CORP would block the export's own CSS and images.)
async function serve(request: Request, context: Context) {
  const [id, token, ...rest] = (await context.params).path;
  const { previewFile, previewCsp } = await import("@/capture-service/src/service.mjs");
  const file = id && token ? await previewFile(id, token, rest.join("/")) : null;
  if (!file) return new Response("Preview not available.", { status: 404, headers: { "Content-Type": "text/plain", "Cache-Control": "no-store" } });
  const headers = {
    "Content-Type": file.type,
    "Content-Security-Policy": previewCsp("'self'"),
    "X-Content-Type-Options": "nosniff",
    "Referrer-Policy": "no-referrer",
    "Cache-Control": "private, no-store",
    "X-Robots-Tag": "noindex, nofollow",
    // Fonts are CORS requests; from the sandboxed (opaque-origin) document they need this.
    "Access-Control-Allow-Origin": "*",
  };
  if (request.method === "HEAD") return new Response(null, { headers });
  return new Response(Readable.toWeb(createReadStream(file.path)) as unknown as ReadableStream, { headers });
}

export const GET = serve;
export const HEAD = serve;
