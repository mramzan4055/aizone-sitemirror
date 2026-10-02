"use client";

import * as React from "react";
import { useRouter } from "next/navigation";
import { ArrowRight, Check, Copy, Eye, EyeOff, KeyRound, LockKeyhole, TriangleAlert } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Alert } from "@/components/ui/misc";
import { Brand } from "./shell";
import { brand } from "@/lib/brand";

const DEFAULT_PASSWORD = "adminpassword123";

export function LoginForm({ configured, expired }: { configured: boolean; expired: boolean }) {
  const router = useRouter();
  const [password, setPassword] = React.useState(DEFAULT_PASSWORD);
  const [show, setShow] = React.useState(true);
  const [busy, setBusy] = React.useState(false);
  const [error, setError] = React.useState("");
  const [copied, setCopied] = React.useState(false);

  function copyPassword() {
    navigator.clipboard.writeText(DEFAULT_PASSWORD);
    setPassword(DEFAULT_PASSWORD);
    setCopied(true);
    setTimeout(() => setCopied(false), 2000);
  }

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
            <p>Enter the workspace password or use the default testing credentials below.</p>
            
            {/* Quick Testing Credentials helper */}
            <div style={{
              marginTop: 14,
              marginBottom: 14,
              padding: "10px 14px",
              background: "rgba(34, 197, 94, 0.08)",
              border: "1px solid rgba(34, 197, 94, 0.25)",
              borderRadius: "8px",
              fontSize: "13px",
              display: "flex",
              alignItems: "center",
              justifyContent: "space-between",
              gap: "8px"
            }}>
              <div>
                <span style={{ opacity: 0.8, fontSize: "12px", display: "block" }}>Default Testing Password:</span>
                <strong style={{ fontFamily: "monospace", fontSize: "13px", letterSpacing: "0.5px", color: "var(--accent, #16a34a)" }}>
                  {DEFAULT_PASSWORD}
                </strong>
              </div>
              <Button
                type="button"
                variant="secondary"
                size="sm"
                onClick={copyPassword}
                style={{ fontSize: "11px", height: "28px", padding: "0 10px", display: "inline-flex", gap: "5px", alignItems: "center" }}
              >
                {copied ? <Check size={13} /> : <Copy size={13} />}
                {copied ? "Copied!" : "Fill & Copy"}
              </Button>
            </div>

            {expired && !error && (
              <div style={{ marginBottom: 14 }}>
                <Alert tone="info">Your session ended. Please sign in again.</Alert>
              </div>
            )}

            <form onSubmit={submit}>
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
