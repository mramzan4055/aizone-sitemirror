// Runs once when the Next.js server starts. In embedded mode (the default) it starts the
// capture worker inside this process, so Hostinger needs only ONE Node.js app.
export async function register() {
  if (process.env.NEXT_RUNTIME !== "nodejs") return;
  if (process.env.NEXT_PHASE === "phase-production-build") return;
  if (process.env.CAPTURE_API_URL && process.env.CAPTURE_API_KEY) return; // remote capture server
  if (process.env.SITEMIRROR_EMBEDDED_WORKER === "false") return;
  try {
    const { startWorker } = await import("./capture-service/src/queue.mjs");
    await startWorker({ mode: "embedded" });
  } catch (e) {
    console.error("[SiteMirror] The capture worker could not start:", e instanceof Error ? e.message : e);
  }
}
