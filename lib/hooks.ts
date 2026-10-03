"use client";

import { useCallback, useEffect, useRef, useState, useSyncExternalStore } from "react";
import { api, isActive, withSummary, type Health, type Project, type ProjectSummary } from "./sitemirror";
import { THEME_KEY } from "./theme-script";

/* ------------------------------------------------------------------ URL routing */
export type View = "overview" | "projects" | "activity" | "setup" | "guide" | "project" | "sample";
export type Route = { view: View; id?: string; tab?: string };
const VIEWS: View[] = ["overview", "projects", "activity", "setup", "guide", "project", "sample"];

function parseRoute(search: string): Route {
  const q = new URLSearchParams(search);
  const id = q.get("project") || undefined;
  const tab = q.get("tab") || undefined;
  if (id) return { view: "project", id, tab };
  if (q.get("view") === "sample") return { view: "sample", tab };
  const view = q.get("view") as View;
  return { view: VIEWS.includes(view) ? view : "overview" };
}
function toSearch(r: Route) {
  const q = new URLSearchParams();
  if (r.view === "project" && r.id) q.set("project", r.id);
  else if (r.view !== "overview") q.set("view", r.view);
  if (r.tab && r.tab !== "overview") q.set("tab", r.tab);
  const s = q.toString();
  return s ? "?" + s : location.pathname;
}
const listeners = new Set<() => void>();
const subscribe = (cb: () => void) => {
  listeners.add(cb);
  window.addEventListener("popstate", cb);
  return () => {
    listeners.delete(cb);
    window.removeEventListener("popstate", cb);
  };
};

/** Keeps the current screen in the URL so refresh, back/forward and shared links work. */
export function useRoute(): [Route, (r: Route, opts?: { replace?: boolean }) => void] {
  const search = useSyncExternalStore(subscribe, () => location.search, () => "");
  const route = parseRoute(search);
  const navigate = useCallback((r: Route, opts?: { replace?: boolean }) => {
    const url = toSearch(r);
    if (opts?.replace) history.replaceState(null, "", url);
    else history.pushState(null, "", url);
    listeners.forEach(l => l());
    if (!opts?.replace) window.scrollTo({ top: 0 });
  }, []);
  return [route, navigate];
}

/* ------------------------------------------------------------------ clock */
/** Current time that re-renders every `intervalMs` (keeps render functions pure). */
export function useNow(intervalMs = 30000) {
  const [now, setNow] = useState(() => Date.now());
  useEffect(() => {
    const t = setInterval(() => setNow(Date.now()), intervalMs);
    return () => clearInterval(t);
  }, [intervalMs]);
  return now;
}

/* ------------------------------------------------------------------ polling */
function usePoll(fn: () => Promise<void>, intervalMs: number | null) {
  const saved = useRef(fn);
  useEffect(() => {
    saved.current = fn;
  }, [fn]);
  useEffect(() => {
    if (intervalMs === null) return;
    let timer: ReturnType<typeof setTimeout>;
    let stopped = false;
    const tick = async () => {
      if (!document.hidden) await saved.current().catch(() => {});
      if (!stopped) timer = setTimeout(tick, intervalMs);
    };
    timer = setTimeout(tick, intervalMs);
    const onVisible = () => {
      if (!document.hidden) saved.current().catch(() => {});
    };
    document.addEventListener("visibilitychange", onVisible);
    return () => {
      stopped = true;
      clearTimeout(timer);
      document.removeEventListener("visibilitychange", onVisible);
    };
  }, [intervalMs]);
}

export function useProjects() {
  const [projects, setProjects] = useState<ProjectSummary[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const refresh = useCallback(async () => {
    try {
      const r = await api<{ projects: ProjectSummary[] }>("projects");
      setProjects(r.projects);
      setError("");
    } catch (e) {
      setError((e as Error).message);
    } finally {
      setLoading(false);
    }
  }, []);
  useEffect(() => {
    // Initial load; later loads come from polling.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    refresh();
  }, [refresh]);
  const anyActive = projects.some(p => isActive(p.status));
  usePoll(refresh, anyActive ? 3000 : 15000);
  return { projects, loading, error, refresh };
}

export function useProject(id: string | undefined) {
  const [project, setProject] = useState<Project | null>(null);
  const [error, setError] = useState("");
  const refresh = useCallback(async () => {
    if (!id) return;
    try {
      const p = await api<Project>("projects/" + id);
      setProject(withSummary(p));
      setError("");
    } catch (e) {
      setError((e as Error).message);
    }
  }, [id]);
  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect
    setProject(null);
    setError("");
    refresh();
  }, [refresh]);
  usePoll(refresh, id ? (project && isActive(project.status) ? 2500 : 20000) : null);
  return { project, error, refresh, setProject };
}

export function useHealth(busy = false) {
  const [health, setHealth] = useState<Health | null>(null);
  const refresh = useCallback(async () => {
    try {
      setHealth(await api<Health>("health"));
    } catch (e) {
      setHealth({ connected: false, worker: { lastError: (e as Error).message } });
    }
  }, []);
  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect
    refresh();
  }, [refresh]);
  usePoll(refresh, busy ? 4000 : 15000);
  return { health, refresh };
}

/* ------------------------------------------------------------------ theme */
// Two-state toggle: follow the system, or pin the opposite. Stored per browser.
function systemDark() {
  return window.matchMedia("(prefers-color-scheme: dark)").matches;
}
function readPinned(): "light" | "dark" | null {
  try {
    const v = localStorage.getItem(THEME_KEY);
    return v === "light" || v === "dark" ? v : null;
  } catch {
    return null;
  }
}
const themeListeners = new Set<() => void>();
function subscribeTheme(cb: () => void) {
  themeListeners.add(cb);
  const mq = window.matchMedia("(prefers-color-scheme: dark)");
  mq.addEventListener("change", cb);
  return () => {
    themeListeners.delete(cb);
    mq.removeEventListener("change", cb);
  };
}
function applyTheme(pinned: "light" | "dark" | null) {
  const root = document.documentElement;
  root.classList.remove("theme-light", "theme-dark");
  if (pinned) root.classList.add("theme-" + pinned);
  const meta = document.querySelector('meta[name="color-scheme"]');
  if (meta) meta.setAttribute("content", pinned || "light dark");
}
export function useTheme() {
  const snapshot = useSyncExternalStore(subscribeTheme, () => `${readPinned() || ""}|${systemDark() ? "dark" : "light"}`, () => "|light");
  const [pinnedRaw, system] = snapshot.split("|");
  const pinned = (pinnedRaw || null) as "light" | "dark" | null;
  const effective = pinned || (system as "light" | "dark");
  const toggle = useCallback(() => {
    const next = pinned ? null : effective === "dark" ? "light" : "dark";
    try {
      if (next) localStorage.setItem(THEME_KEY, next);
      else localStorage.removeItem(THEME_KEY);
    } catch {
      /* storage unavailable: still apply for this page view */
    }
    applyTheme(next);
    themeListeners.forEach(l => l());
  }, [pinned, effective]);
  return { effective, pinned, toggle };
}
