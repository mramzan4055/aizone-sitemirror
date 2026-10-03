"use client";

import * as React from "react";
import { Cpu, RefreshCw, Server } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Skeleton } from "@/components/ui/controls";
import { Alert, Badge } from "@/components/ui/misc";
import { CheckIcon } from "./bits";
import { PageHeader } from "./screens";
import { api, type BrowserTest, type Diagnostics, type Health } from "@/lib/sitemirror";

const ENV = [
  { name: "ADMIN_PASSWORD", need: "Required", desc: "Password for this dashboard (8+ characters)." },
  { name: "DATA_DIR", need: "Recommended", desc: "Where captures are stored. Defaults to ~/sitemirror-data, outside the app folder, so redeploys keep your projects." },
  { name: "SESSION_SECRET", need: "Optional", desc: "32+ random characters. Keeps people signed in when you change the password." },
  { name: "CHROMIUM_SANDBOX", need: "Optional", desc: "auto (default), true or false. Shared hosting usually needs auto." },
  { name: "CHROMIUM_EXECUTABLE_PATH", need: "Optional", desc: "Use a specific Chrome/Chromium binary instead of the bundled one." },
  { name: "CHROMIUM_RUNTIME_DIR", need: "Recommended on EACCES", desc: "Persistent executable Chromium cache. V5.5 auto-probes paths; set this only to force a known executable Hostinger path." },
  { name: "CHROMIUM_KEEPALIVE", need: "Recommended", desc: "true (default). Keeps one warm backend Chromium process supervised for automatic crash/startup recovery." },
  { name: "CHROMIUM_ACTIVE_PROBE_MS", need: "Optional", desc: "60000 default. While idle, actively verifies Chromium can open a page; a failed probe triggers automatic recycling." },
  { name: "FIGMA_PLUGIN_ID", need: "One-time for Figma", desc: "Figma-assigned development plugin ID. Once set, every generated importer ZIP contains a valid ready manifest." },
  { name: "CAPTURE_API_URL / CAPTURE_API_KEY", need: "Advanced", desc: "Send captures to a separate capture server instead of running them in this app." },
];

export function Setup({ health, refreshHealth }: { health: Health | null; refreshHealth: () => void }) {
  const [diag, setDiag] = React.useState<Diagnostics | null>(null);
  const [error, setError] = React.useState("");
  const [test, setTest] = React.useState<BrowserTest | null>(null);
  const [testing, setTesting] = React.useState(false);
  const [loading, setLoading] = React.useState(false);

  const load = React.useCallback(async () => {
    setLoading(true);
    try {
      setDiag(await api<Diagnostics>("diagnostics"));
      setError("");
    } catch (e) {
      setError((e as Error).message);
    } finally {
      setLoading(false);
    }
  }, []);
  React.useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect
    load();
  }, [load]);

  async function runTest() {
    setTesting(true);
    try {
      const r = await api<BrowserTest>("diagnostics/browser", {});
      setTest(r);
      if (r.ok) toast.success("Browser works", { description: r.reused ? `${r.source} is already warm and connected.` : `${r.source} started in ${((r.launchMs || r.totalMs) / 1000).toFixed(1)} s.` });
      else toast.error("Browser could not start", { description: "See the details below." });
      await load();
      refreshHealth();
    } catch (e) {
      toast.error((e as Error).message);
    } finally {
      setTesting(false);
    }
  }

  const mode = diag?.mode || health?.mode;
  const failing = diag?.checks.filter(c => c.level === "error") || [];

  return (
    <>
      <PageHeader
        eyebrow="System"
        title="System status"
        desc="Everything SiteMirror needs to capture websites on this server — and how to fix anything that is missing."
        actions={
          <>
            <Button variant="secondary" loading={loading} onClick={load}>
              {!loading && <RefreshCw aria-hidden />} Re-check
            </Button>
            <Button variant="primary" loading={testing} onClick={runTest}>
              {!testing && <Cpu aria-hidden />} Test browser
            </Button>
          </>
        }
      />
      {error && <Alert tone="danger">{error}</Alert>}
      {!error && failing.length > 0 && (
        <Alert tone="danger">
          <strong>{failing.length} check{failing.length === 1 ? "" : "s"} failing.</strong> Captures cannot run until {failing.length === 1 ? "it is" : "they are"} fixed.
        </Alert>
      )}

      <div className="two-col" style={{ marginTop: error || failing.length ? 18 : 0 }}>
        <div className="stack">
          <section className="card card-body">
            <div className="row" style={{ justifyContent: "space-between", marginBottom: 6 }}>
              <h2 className="card-title">Health checks</h2>
              {diag && <span className="subtle mono" style={{ fontSize: 12 }}>v{diag.version} · {diag.node} · {diag.platform}</span>}
            </div>
            <div className="checks">
              {!diag
                ? Array.from({ length: 5 }, (_, i) => <Skeleton key={i} style={{ height: 40, margin: "10px 0" }} />)
                : diag.checks.map(c => (
                    <div className="check-row" key={c.id}>
                      <CheckIcon level={c.level} />
                      <div style={{ minWidth: 0 }}>
                        <div className="label">{c.label}</div>
                        <div className="detail">{c.detail}</div>
                      </div>
                      <Badge tone={c.level === "ok" ? "success" : c.level === "warn" ? "warning" : "danger"}>{c.level === "ok" ? "OK" : c.level === "warn" ? "Check" : "Fix"}</Badge>
                    </div>
                  ))}
            </div>
          </section>

          {test && (
            <section className="card card-body stack-sm">
              <h2 className="card-title">Browser test</h2>
              {test.ok ? (
                <Alert tone="success">
                  <strong>{test.source}</strong> · Chromium {test.version} {test.reused ? "was already running" : `started in ${((test.launchMs ?? test.totalMs) / 1000).toFixed(1)} s`}{test.sandbox ? " with its OS sandbox" : " without the OS sandbox (normal on shared hosting)"}. {test.persistent ? "Persistent backend supervision is active." : ""}
                </Alert>
              ) : (
                <Alert tone="danger">
                  <strong>No browser could start.</strong> {test.error}
                </Alert>
              )}
              {test.attempts && test.attempts.length > 0 && (
                <details className="issue-group">
                  <summary>Attempts that did not work ({test.attempts.length})</summary>
                  {test.attempts.map((a, i) => (
                    <div className="issue-item" style={{ gridTemplateColumns: "1fr" }} key={i}>
                      <strong>{a.source}</strong>
                      <span className="issue-url">{a.error}</span>
                    </div>
                  ))}
                </details>
              )}
              {!test.ok && (
                <p className="field-hint">
                  V5.5 execution-probes each Chromium runtime root and automatically skips paths that return <code>EACCES</code>/<code>noexec</code>. Check the failed attempts above. If needed, set <code>CHROMIUM_RUNTIME_DIR</code> to a known executable path under your Hostinger account and restart the app.
                </p>
              )}
            </section>
          )}
        </div>

        <aside className="stack">
          <section className="card card-body">
            <div className="row" style={{ gap: 12, marginBottom: 12 }}>
              <span className="side-icon accent">
                <Server aria-hidden />
              </span>
              <div>
                <h2 className="card-title">{mode === "remote" ? "Remote capture server" : "All-in-one mode"}</h2>
                <p className="card-desc">{mode === "remote" ? "Captures run on the server at CAPTURE_API_URL." : "The capture worker runs inside this app. No second server needed."}</p>
              </div>
            </div>
            {diag && (
              <dl className="dl">
                <dt>Data folder</dt>
                <dd className="mono" style={{ fontSize: 12 }}>{diag.dataDir}</dd>
                <dt>Worker</dt>
                <dd>{health?.workerOnline ? "Online" : "Offline"}{health?.worker?.current ? ` · capturing ${health.worker.current.name}` : ""}</dd>
                <dt>Queue</dt>
                <dd>{health?.activeJobs ?? 0} running or waiting</dd>
                <dt>Chromium</dt>
                <dd>{health?.browser?.connected ? `Warm · supervised${health.browser.keeperPage ? " · keeper active" : ""}${health.browser.probing ? " · probing" : health.browser.lastProbeOkAt ? " · idle probe OK" : ""}${health.browser.totalRestarts ? ` · ${health.browser.totalRestarts} recovered` : ""}${health.browser.probeFailures ? ` · ${health.browser.probeFailures} probe failure${health.browser.probeFailures === 1 ? "" : "s"}` : ""}` : health?.browser?.supervising ? "Recovering automatically" : "Not ready"}</dd>
                {health?.browser?.source && <><dt>Browser source</dt><dd className="mono" style={{ fontSize: 12 }}>{health.browser.source}</dd></>}
              </dl>
            )}
          </section>
          <section className="card card-body">
            <h2 className="card-title" style={{ marginBottom: 12 }}>Environment variables</h2>
            <div className="stack-sm env-table">
              {ENV.map(e => (
                <div key={e.name} style={{ fontSize: 13 }}>
                  <div className="row-wrap" style={{ gap: 6 }}>
                    <code>{e.name}</code>
                    <span className="subtle" style={{ fontSize: 11.5 }}>{e.need}</span>
                  </div>
                  <p className="subtle" style={{ marginTop: 3, fontSize: 12.5 }}>{e.desc}</p>
                </div>
              ))}
            </div>
            <p className="field-hint" style={{ marginTop: 14 }}>On Hostinger: hPanel → Websites → your Node.js app → Environment variables. Restart the app after changes. Full steps are in docs/HOSTINGER.md.</p>
          </section>
        </aside>
      </div>
    </>
  );
}
