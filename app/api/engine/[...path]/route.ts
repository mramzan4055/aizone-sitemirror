async function getConfig(): Promise<Record<string, string>> {
  if (process.env.VERCEL || process.env.CAPTURE_SERVICE_URL) return process.env as Record<string, string>;
  try {
    // The variable specifier avoids bundling Cloudflare's runtime-only module in Next.js.
    const runtimeModule = 'cloudflare:' + 'workers';
    const cf = await import(/* webpackIgnore: true */ runtimeModule);
    return { ...process.env, ...(cf.env as any) } as Record<string, string>;
  } catch {
    return (process.env || {}) as Record<string, string>;
  }
}

async function proxy(request: Request, context: { params: Promise<{path: string[]}> }) {
  const config = await getConfig();
  const { path } = await context.params;
  // Vercel injects the private URL at request time; legacy deployments use CAPTURE_API_URL.
  const captureApiUrl = config.CAPTURE_SERVICE_URL || config.CAPTURE_API_URL;
  if (!captureApiUrl || !config.CAPTURE_API_KEY) {
    if (path.join('/') === 'health') return Response.json({ connected: false, reason: 'Connect your capture service to start capturing.', deployment: 'external-worker-required' });
    return Response.json({error: 'The capture service is not connected. Open Setup for instructions.'}, {status: 503});
  }
  if (!['GET','POST'].includes(request.method)) return new Response(null, {status:405});
  if (request.method !== 'GET') {
    const origin = request.headers.get('origin');
    if (origin) {
      try {
        const originUrl = new URL(origin);
        const host = request.headers.get('x-forwarded-host') || request.headers.get('host') || new URL(request.url).host;
        if (origin !== new URL(request.url).origin && originUrl.host !== host) {
          return Response.json({error:'Invalid origin'}, {status:403});
        }
      } catch {
        return Response.json({error:'Invalid origin'}, {status:403});
      }
    }
  }
  // Only explicit API paths. Never proxy arbitrary URLs or captured HTML.
  const route = path.join('/');

  // Isolated preview proxy
  const isPreview = path[0] === 'p';
  if (isPreview) {
    if (!/^p\/[a-f0-9-]+(?:\/[a-f0-9]+(?:\/.*)?)?$/.test(route)) return new Response(null,{status:404});
    // A single Vercel HTTP service cannot expose the second isolated preview port.
    // Never serve captured HTML on the dashboard origin under the service binding.
    if (config.CAPTURE_SERVICE_URL) return new Response('Isolated preview requires a separate preview origin.', {status:503});
    try {
      const previewUpstream = new URL('/' + route, config.LOCAL_PREVIEW_URL || 'http://127.0.0.1:4011');
      const res = await fetch(previewUpstream, { method: request.method, signal: AbortSignal.timeout(15000), redirect: 'manual' });
      const headers = new Headers();
      for (const [k, v] of res.headers.entries()) {
        headers.set(k, v);
      }
      return new Response(res.body, { status: res.status, headers });
    } catch {
      return new Response('Preview unavailable', { status: 502 });
    }
  }

  // Only explicit API paths. Never proxy arbitrary URLs or captured HTML.
  if (!/^(health|projects|projects\/[a-f0-9-]+(?:\/(capture|cancel|retry|file))?)$/.test(route)) return new Response(null,{status:404});
  try {
    const upstream = new URL('/api/' + route, captureApiUrl);
    upstream.search = new URL(request.url).search;
    const body = request.method === 'POST' ? await request.text() : undefined;
    if (body && body.length > 65536) return new Response(null,{status:413});
    const res = await fetch(upstream, {method:request.method,headers:{'Authorization':`Bearer ${config.CAPTURE_API_KEY}`,'Content-Type':'application/json'},body,signal:AbortSignal.timeout(25000),redirect:'manual'});
    if (res.status >= 300 && res.status < 400) return Response.json({error:'Upstream redirect blocked.'},{status:502});
    const headers = new Headers({'Cache-Control':'no-store','X-Content-Type-Options':'nosniff'});
    for(const key of ['Content-Type','Content-Disposition']) { const val=res.headers.get(key); if(val) headers.set(key,val); }
    return new Response(res.body, {status:res.status,headers});
  } catch { return Response.json({error:'Capture service unavailable. Your saved jobs will resume when it reconnects.'},{status:502}); }
}
export const GET = proxy;
export const POST = proxy;
