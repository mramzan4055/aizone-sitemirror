process.env.NEXT_CPU_NUM = process.env.NEXT_CPU_NUM || "1";

const dev = process.env.NODE_ENV === "development";

// Content Security Policy for the dashboard itself. Captured sites are never rendered
// here — they are served from /preview with their own sandboxed CSP.
const csp = [
  "default-src 'self'",
  `script-src 'self' 'unsafe-inline'${dev ? " 'unsafe-eval'" : ""}`,
  "style-src 'self' 'unsafe-inline'",
  "img-src 'self' data: blob:",
  "font-src 'self' data:",
  "connect-src 'self'",
  "frame-src 'self' https: http://localhost:* http://127.0.0.1:*",
  "frame-ancestors 'self'",
  "form-action 'self'",
  "base-uri 'self'",
  "object-src 'none'",
].join("; ");

// Export a plain object (not a function): Hostinger's Next.js deploy requires it and
// automatically switches the build to `output: "standalone"`.
/** @type {import('next').NextConfig} */
const nextConfig = {
  output: "standalone",
  experimental: {
    cpus: 1,
    workerThreads: false,
  },
  typescript: {
    ignoreBuildErrors: true,
  },
  poweredByHeader: false,
  reactStrictMode: true,
  skipTrailingSlashRedirect: true,
  // Loaded with Node's own module loader at runtime instead of being bundled.
  serverExternalPackages: [
    "playwright",
    "playwright-core",
    "@sparticuz/chromium",
    "cheerio",
    "jszip",
    "pngjs",
    "pixelmatch",
    "postcss",
    "postcss-value-parser",
    "robots-parser",
    "parse-srcset",
    "ipaddr.js",
    "mime-types",
  ],
  // The bundled Chromium is read from disk at runtime, so file tracing cannot see it.
  // Without this, standalone builds (Hostinger) would ship without a browser.
  outputFileTracingIncludes: {
    "/**": ["./node_modules/@sparticuz/chromium/bin/**", "./node_modules/@sparticuz/chromium/build/**", "./node_modules/playwright-core/**"],
  },
  async headers() {
    return [
      {
        // The sample export is shown in a sandboxed iframe; its web fonts are CORS requests.
        source: "/sample/export/:path*",
        headers: [{ key: "Access-Control-Allow-Origin", value: "*" }],
      },
      {
        source: "/((?!preview/).*)",
        headers: [
          { key: "Content-Security-Policy", value: csp },
          { key: "X-Frame-Options", value: "SAMEORIGIN" },
          { key: "X-Content-Type-Options", value: "nosniff" },
          { key: "Referrer-Policy", value: "strict-origin-when-cross-origin" },
          { key: "Permissions-Policy", value: "camera=(), microphone=(), geolocation=(), payment=()" },
          { key: "X-Robots-Tag", value: "noindex, nofollow" },
        ],
      },
    ];
  },
};

export default nextConfig;
