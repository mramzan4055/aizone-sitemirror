import { requestAuthenticated, sameOrigin } from "@/lib/server/auth";
import { engineMode, embedded, remote, json, ROUTE_PATTERN } from "@/lib/server/engine";

export const runtime = "nodejs";
export const dynamic = "force-dynamic";

type Context = { params: Promise<{ path: string[] }> };

async function handler(request: Request, context: Context) {
  if (!requestAuthenticated(request)) return json({ error: "Your session has ended. Sign in again.", code: "unauthenticated" }, 401);
  if (request.method === "POST" && !sameOrigin(request)) return json({ error: "Request blocked: it did not come from this dashboard." }, 403);
  const { path } = await context.params;
  const route = path.map(decodeURIComponent).join("/");
  if (!ROUTE_PATTERN.test(route)) return json({ error: "Not found." }, 404);
  return engineMode() === "remote" ? remote(request, route) : embedded(request, route);
}

export const GET = handler;
export const POST = handler;
