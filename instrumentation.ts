// Runs once when the Next.js server starts. In embedded mode (the default) it starts the
// capture worker and the persistent Chromium supervisor inside this process, so Hostinger
// needs only ONE managed Node.js app. Closing a user's browser/frontend does not affect it.
export async function register() {
  if (process.env.NEXT_RUNTIME !== "nodejs") return;
  if (process.env.NEXT_PHASE === "phase-production-build") return;
  if (process.env.CAPTURE_API_URL && process.env.CAPTURE_API_KEY) return; // remote capture server owns Chromium
  if (process.env.SITEMIRROR_EMBEDDED_WORKER === "false") return;
  try {
    const [{ startWorker }, { startBrowserSupervisor }] = await Promise.all([
      // @ts-ignore
      import("./capture-service/src/queue.mjs"),
      // @ts-ignore
      import("./capture-service/src/browser.mjs"),
    ]);
    await startWorker({ mode: "embedded" });
    startBrowserSupervisor({ prewarm: true });
  } catch (e) {
    console.error("[SiteMirror] Embedded capture services could not start:", e instanceof Error ? e.message : e);
  }
}
