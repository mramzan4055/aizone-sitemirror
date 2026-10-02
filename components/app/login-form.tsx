"use client";

import * as React from "react";
import { useRouter } from "next/navigation";
import { ArrowRight, Eye, EyeOff, KeyRound, LockKeyhole, TriangleAlert } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Alert } from "@/components/ui/misc";
import { Brand } from "./shell";
import { brand } from "@/lib/brand";

export function LoginForm({ configured, expired }: { configured: boolean; expired: boolean }) {
  const router = useRouter();
  const [password, setPassword] = React.useState("");
  const [show, setShow] = React.useState(false);
  const [busy, setBusy] = React.useState(false);
  const [error, setError] = React.useState("");

  async function submit(e: React.FormEvent) {
    e.preventDefault();
    setBusy(true);
    setError("");
    try {
      const res = await fetch("/api/auth/login", { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ password }) });
      const data = (await res.json().catch(() => ({}))) as { error?: string };
      if (!res.ok) throw new Error(data.error || "Sign-in failed. Try again.");
      router.replace("/");
      router.refresh();
    } catch (err) {
      setError((err as Error).message);
      setBusy(false);
    }
  }

  return (
    <main className="auth">
      <div className="auth-card">
        <Brand />
        {configured ? (
          <>
            <h1>Sign in to your workspace</h1>
            <p>Enter the workspace password to continue.</p>
            {expired && !error && (
              <div style={{ marginTop: 16 }}>
                <Alert tone="info">Your session ended. Please sign in again.</Alert>
              </div>
            )}
            <form onSubmit={submit}>
              <div style={{ margin: "14px 0 16px", padding: "10px 12px", background: "rgba(255, 255, 255, 0.04)", border: "1px solid rgba(255, 255, 255, 0.1)", borderRadius: "8px", display: "flex", alignItems: "center", justifyContent: "space-between", gap: "8px" }}>
                <div style={{ fontSize: "13px" }}>
                  <span style={{ opacity: 0.7 }}>Trial Password: </span>
                  <code style={{ background: "rgba(255, 255, 255, 0.1)", padding: "2px 6px", borderRadius: "4px", fontWeight: 600, color: "var(--accent, #60a5fa)" }}>admin12345</code>
                </div>
                <button
                  type="button"
                  onClick={() => setPassword("admin12345")}
                  style={{
                    fontSize: "12px",
                    padding: "4px 8px",
                    borderRadius: "4px",
                    border: "1px solid rgba(255, 255, 255, 0.2)",
                    background: "rgba(255, 255, 255, 0.08)",
                    color: "inherit",
                    cursor: "pointer",
                    fontWeight: 500,
                  }}
                >
                  Auto-fill
                </button>
              </div>
              <div className="field">
                <label className="field-label" htmlFor="password">
                  Password
                </label>
                <div className="input-group">
                  <LockKeyhole aria-hidden />
                  <input id="password" className="input" type={show ? "text" : "password"} autoComplete="current-password" required autoFocus value={password} onChange={e => setPassword(e.target.value)} />
                  <Button variant="ghost" size="sm" icon className="input-suffix" style={{ ["--btn-h" as string]: "30px" }} onClick={() => setShow(s => !s)} aria-label={show ? "Hide password" : "Show password"}>
                    {show ? <EyeOff /> : <Eye />}
                  </Button>
                </div>
              </div>
              {error && (
                <Alert tone="danger" icon={<TriangleAlert aria-hidden />}>
                  {error}
                </Alert>
              )}
              <Button variant="primary" size="lg" type="submit" block loading={busy}>
                Sign in {!busy && <ArrowRight aria-hidden />}
              </Button>
            </form>
          </>
        ) : (
          <>
            <h1>One step before you start</h1>
            <p>This workspace has no password yet, so it is locked for your protection.</p>
            <div style={{ marginTop: 18 }}>
              <Alert tone="warning" icon={<KeyRound aria-hidden />}>
                Add an environment variable named <code>ADMIN_PASSWORD</code> (at least 8 characters) in your hosting panel, then restart the app and reload this page.
              </Alert>
            </div>
          </>
        )}
        <div className="auth-foot">
          {brand.company} {brand.product} · Private workspace
        </div>
      </div>
    </main>
  );
}
