"use client";

import * as React from "react";
import { Dialog as DialogPrimitive } from "radix-ui";
import { Activity, BookOpen, ChevronRight, FolderKanban, LayoutDashboard, LogOut, Menu as MenuIcon, Moon, Plus, Stethoscope, Sun } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Tip } from "@/components/ui/controls";
import { Menu, MenuContent, MenuItem, MenuLabel, MenuSeparator, MenuTrigger } from "@/components/ui/overlays";
import { brand } from "@/lib/brand";
import { useTheme, type Route, type View } from "@/lib/hooks";
import type { Health } from "@/lib/sitemirror";

export function BrandMark() {
  return (
    <span className="brand-mark" aria-hidden>
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinejoin="round">
        <rect x="3.5" y="6" width="11" height="13" rx="2" />
        <rect x="9.5" y="3" width="11" height="13" rx="2" fill="currentColor" fillOpacity=".22" />
      </svg>
    </span>
  );
}

export function Brand() {
  return (
    <div className="brand">
      <BrandMark />
      <div>
        <div className="brand-name">{brand.product}</div>
        <span className="brand-sub">by {brand.company}</span>
      </div>
    </div>
  );
}

const MAIN_NAV: { id: View; label: string; icon: React.ElementType }[] = [
  { id: "overview", label: "Overview", icon: LayoutDashboard },
  { id: "projects", label: "Projects", icon: FolderKanban },
  { id: "activity", label: "Activity", icon: Activity },
];
const HELP_NAV: { id: View; label: string; icon: React.ElementType }[] = [
  { id: "setup", label: "System status", icon: Stethoscope },
  { id: "guide", label: "Capture guide", icon: BookOpen },
];

export function serviceState(health: Health | null, activeCount = 0): { tone: "ok" | "warn" | "bad" | ""; title: string; detail: string } {
  if (!health) return { tone: "", title: "Checking service…", detail: "One moment" };
  if (!health.connected) return { tone: "bad", title: "Service unreachable", detail: "Open System status" };
  if (!health.workerOnline) return { tone: "warn", title: "Worker offline", detail: "Captures will wait in the queue" };
  if (activeCount > 0) return { tone: "ok", title: "Capturing now", detail: health.worker?.current?.name || `${activeCount} job${activeCount === 1 ? "" : "s"} in the queue` };
  return { tone: "ok", title: "Ready to capture", detail: health.mode === "remote" ? "Remote capture server" : "Worker running in this app" };
}

export function Sidebar({ route, go, onNew, activeCount, projectCount, health }: { route: Route; go: (v: View) => void; onNew: () => void; activeCount: number; projectCount: number; health: Health | null }) {
  const current = route.view === "project" || route.view === "sample" ? "projects" : route.view;
  const s = serviceState(health, activeCount);
  const item = (n: { id: View; label: string; icon: React.ElementType }) => (
    <button key={n.id} className="nav-item" aria-current={current === n.id ? "page" : undefined} onClick={() => go(n.id)}>
      <n.icon aria-hidden />
      {n.label}
      {n.id === "activity" && activeCount > 0 && <span className="count" style={{ background: "var(--info-soft)", color: "var(--info)" }}>{activeCount}</span>}
      {n.id === "projects" && projectCount > 0 && <span className="count">{projectCount}</span>}
    </button>
  );
  return (
    <aside className="sidebar">
      <Brand />
      <Button variant="primary" className="nav-cta" onClick={onNew}>
        <Plus aria-hidden />
        New capture
        <span className="kbd hide-sm" style={{ marginLeft: "auto", background: "transparent", color: "inherit", borderColor: "rgb(255 255 255 / .35)" }} aria-hidden>
          N
        </span>
      </Button>
      <nav className="nav" aria-label="Workspace">
        {MAIN_NAV.map(item)}
        <div className="nav-label">Help</div>
        {HELP_NAV.map(item)}
      </nav>
      <div className="sidebar-foot">
        <button className="service-pill" onClick={() => go("setup")}>
          <span className={`status-dot ${s.tone}`} aria-hidden />
          <span className="grow">
            <strong>{s.title}</strong>
            <span className="truncate" style={{ display: "block" }}>{s.detail}</span>
          </span>
        </button>
      </div>
    </aside>
  );
}

export function MobileNav({ open, onOpenChange, children }: { open: boolean; onOpenChange: (v: boolean) => void; children: React.ReactNode }) {
  return (
    <DialogPrimitive.Root open={open} onOpenChange={onOpenChange}>
      <DialogPrimitive.Portal>
        <DialogPrimitive.Overlay className="dialog-overlay" />
        <DialogPrimitive.Content className="drawer-content" aria-describedby={undefined}>
          <DialogPrimitive.Title className="sr-only">Navigation</DialogPrimitive.Title>
          {children}
        </DialogPrimitive.Content>
      </DialogPrimitive.Portal>
    </DialogPrimitive.Root>
  );
}

export function Topbar({ crumbs, onMenu, onSignOut }: { crumbs: { label: string; onClick?: () => void }[]; onMenu: () => void; onSignOut: () => void }) {
  const { effective, pinned, toggle } = useTheme();
  const themeLabel = pinned ? "Use system theme" : effective === "dark" ? "Switch to light mode" : "Switch to dark mode";
  return (
    <header className="topbar">
      <Button variant="ghost" icon className="menu-trigger" onClick={onMenu} aria-label="Open navigation">
        <MenuIcon />
      </Button>
      <nav className="crumbs" aria-label="Breadcrumb">
        {crumbs.map((c, i) => (
          <React.Fragment key={i}>
            {i > 0 && <ChevronRight aria-hidden className={i === 1 ? "crumb-root" : undefined} />}
            {i === crumbs.length - 1 ? (
              <strong className="truncate">{c.label}</strong>
            ) : (
              <button className={i === 0 ? "crumb-root" : undefined} onClick={c.onClick}>
                {c.label}
              </button>
            )}
          </React.Fragment>
        ))}
      </nav>
      <div className="topbar-actions">
        <Tip content={themeLabel} side="bottom">
          <Button variant="ghost" icon onClick={toggle} aria-label={themeLabel}>
            {effective === "dark" ? <Sun /> : <Moon />}
          </Button>
        </Tip>
        <Menu>
          <MenuTrigger asChild>
            <button className="avatar" aria-label="Account menu">
              {brand.company.slice(0, 2).toUpperCase()}
            </button>
          </MenuTrigger>
          <MenuContent>
            <MenuLabel>{brand.company} workspace</MenuLabel>
            <MenuSeparator />
            <MenuItem onSelect={onSignOut}>
              <LogOut aria-hidden />
              Sign out
            </MenuItem>
          </MenuContent>
        </Menu>
      </div>
    </header>
  );
}
