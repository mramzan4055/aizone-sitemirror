import * as React from "react";
import { cn } from "@/lib/utils";

export type Tone = "neutral" | "success" | "warning" | "danger" | "info" | "brand";

export function Badge({ tone = "neutral", dot, live, children, className, title }: { tone?: Tone; dot?: boolean; live?: boolean; children: React.ReactNode; className?: string; title?: string }) {
  return (
    <span className={cn("badge", tone !== "neutral" && `tone-${tone}`, live && "live", className)} title={title}>
      {dot && <span className="dot" aria-hidden />}
      {children}
    </span>
  );
}

export function Alert({ tone = "info", icon, children, action }: { tone?: Tone; icon?: React.ReactNode; children: React.ReactNode; action?: React.ReactNode }) {
  return (
    <div className={cn("alert", `tone-${tone}`)} role={tone === "danger" ? "alert" : "status"}>
      {icon}
      <div className="grow">{children}</div>
      {action && <div className="alert-action">{action}</div>}
    </div>
  );
}

export function Empty({ icon, title, children, action }: { icon: React.ReactNode; title: string; children?: React.ReactNode; action?: React.ReactNode }) {
  return (
    <div className="empty">
      <div className="empty-icon" aria-hidden>
        {icon}
      </div>
      <h3>{title}</h3>
      {children && <p>{children}</p>}
      {action}
    </div>
  );
}

export function Field({ label, optional, hint, error, children, htmlFor }: { label: React.ReactNode; optional?: boolean; hint?: React.ReactNode; error?: React.ReactNode; children: React.ReactNode; htmlFor?: string }) {
  return (
    <div className="field">
      <label className="field-label" htmlFor={htmlFor}>
        {label}
        {optional && <span className="optional">Optional</span>}
      </label>
      {hint && <span className="field-hint">{hint}</span>}
      {children}
      {error && <span className="field-error">{error}</span>}
    </div>
  );
}
