"use client";

import * as React from "react";
import { AlertTriangle, CircleCheck, Info, Search, X, XCircle } from "lucide-react";
import { Badge } from "@/components/ui/misc";
import { Progress } from "@/components/ui/controls";
import { cn } from "@/lib/utils";
import { STAGES, hueOf, host, progressOf, stageIndex, statusMeta, type Severity } from "@/lib/sitemirror";

export function StatusBadge({ status }: { status: string }) {
  const m = statusMeta[status] || { label: status, tone: "neutral" as const };
  return (
    <Badge tone={m.tone} dot live={m.live}>
      {m.label}
    </Badge>
  );
}

export function SiteAvatar({ url, className }: { url: string; className?: string }) {
  const h = host(url);
  return (
    <span className={cn("site-avatar", className)} style={{ background: hueOf(h) }} aria-hidden>
      {h.replace(/[^a-z0-9]/gi, "").charAt(0) || "?"}
    </span>
  );
}

export function SearchInput({ value, onChange, placeholder, label }: { value: string; onChange: (v: string) => void; placeholder: string; label?: string }) {
  return (
    <div className="input-group">
      <Search aria-hidden />
      <input className="input input-sm" type="search" value={value} onChange={e => onChange(e.target.value)} placeholder={placeholder} aria-label={label || placeholder} />
      {value && (
        <button type="button" className="btn btn-ghost btn-sm btn-icon input-suffix" style={{ ["--btn-h" as string]: "26px" }} onClick={() => onChange("")} aria-label="Clear search">
          <X />
        </button>
      )}
    </div>
  );
}

export function ProgressLine({ p }: { p: { status: string; stage: string; progress?: { done: number; total: number } | null } }) {
  const value = progressOf(p);
  return <Progress value={value} indeterminate={p.status === "queued"} label={`Capture progress ${value}%`} />;
}

export function StageStepper({ stage, status }: { stage: string; status: string }) {
  const current = status === "review" ? 1 : stageIndex(stage);
  const failed = status === "failed" || status === "cancelled";
  return (
    <ol className="stepper" aria-label="Capture stages">
      {STAGES.map((s, i) => {
        const state = current > i || current >= 6 ? "done" : current === i ? (failed ? "failed" : "current") : "";
        return (
          <li key={s.id} className={cn("step", state)} aria-current={state === "current" ? "step" : undefined}>
            <span className="step-bar" />
            {s.label}
          </li>
        );
      })}
    </ol>
  );
}

export const severityIcon: Record<Severity, React.ReactNode> = {
  error: <XCircle className="sev-error" aria-label="Error" />,
  warning: <AlertTriangle className="sev-warning" aria-label="Warning" />,
  info: <Info className="sev-info" aria-label="Note" />,
};

export function CheckIcon({ level }: { level: "ok" | "warn" | "error" }) {
  const tone = level === "ok" ? "tone-success" : level === "warn" ? "tone-warning" : "tone-danger";
  return <span className={cn("check-icon", tone)}>{level === "ok" ? <CircleCheck /> : level === "warn" ? <AlertTriangle /> : <XCircle />}</span>;
}

export function Stat({ label, value, foot, icon, loading }: { label: string; value: React.ReactNode; foot?: React.ReactNode; icon: React.ReactNode; loading?: boolean }) {
  return (
    <div className="card stat">
      <div className="stat-top">
        {label}
        {icon}
      </div>
      <div className="stat-value">{loading ? <span className="skeleton" style={{ display: "block", width: 56, height: 28 }} /> : value}</div>
      {foot && <div className="stat-foot">{foot}</div>}
    </div>
  );
}
