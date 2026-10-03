// Shared client-side types, API client and formatting helpers.

export type Viewport = "desktop" | "tablet" | "mobile";
export type Severity = "error" | "warning" | "info";
export type Status = "queued" | "running" | "review" | "ready" | "ready_with_warnings" | "failed" | "cancelled";

export type Page = { url: string; title?: string; path?: string; key?: string; source: string; status: string; selected: boolean; error?: string; httpStatus?: number; finalUrl?: string; depth?: number };
export type Asset = { url: string; path?: string | null; type?: string; size: number; status: string; error?: string };
export type Issue = { type: string; severity?: Severity; message: string; url: string };
export type Comparison = { page: string; viewport: Viewport; state: string; difference: number; source: string; exported: string; diff: string; overflow: boolean; missingText: string[]; consoleErrors: string[]; sourceMetrics?: Record<string, unknown>; exportMetrics?: Record<string, unknown> };
export type Summary = {
  pagesTotal: number;
  pagesSelected: number;
  pagesCaptured: number;
  pagesFailed: number;
  assetsSaved: number;
  assetsFailed: number;
  bytes: number;
  issues: Record<Severity, number>;
  comparisons: number;
  maxDifference: number;
  stage: string;
  activity: string;
  progress: { done: number; total: number } | null;
  finishedAt: number | null;
  root: string | null;
  viewports: Viewport[];
  figma?: { status: string | null; screens: number; nodes: number; assets: number; components: number; variables: number; captureRevision: number; pluginReady?: boolean; pluginSetup?: string | null } | null;
};
export type ProjectSummary = Summary & { id: string; name: string; url: string; status: Status; task: string; createdAt: number; updatedAt: number };
export type Settings = { mode: "multi" | "single"; maxPages: number; depth: number; include: string[]; exclude: string[]; subdomains: boolean; viewports: Viewport[]; dimensions: Record<string, { width: number; height: number }>; delayMs: number; maxMinutes: number; maxBytes: number; scripts: "safe" | "adaptive" | "preserve"; seoMode: "neutralize" | "source"; settleMs: number };
export type Project = {
  id: string;
  name: string;
  url: string;
  root?: string;
  status: Status;
  task: string;
  stage: string;
  activity: string;
  progress?: { done: number; total: number } | null;
  createdAt: number;
  updatedAt: number;
  finishedAt?: number;
  settings: Settings;
  quick?: boolean;
  pages: Page[];
  assets: Asset[];
  issues: Issue[];
  comparisons: Comparison[];
  previewUrl?: string | null;
  discoveryNote?: string;
  browser?: { source: string; version: string; sandbox: boolean } | null;
  figma?: {
    projectId?: string;
    captureRevision?: number;
    parentProjectId?: string | null;
    status?: string;
    error?: string;
    screens?: number;
    nodes?: number;
    assets?: number;
    components?: number;
    variables?: number;
    typographyStyles?: number;
    fidelity?: Record<string, unknown>;
    maxPixelDifference?: number;
    pluginReady?: boolean;
    pluginSetup?: string;
    fidelityProfile?: "EDITABLE_FIRST" | "BALANCED" | "PIXEL_FIRST";
    components?: "OFF" | "SUGGESTED" | "AGGRESSIVE";
    tokens?: "OFF" | "CSS_ONLY" | "CSS_AND_INFERRED";
    interactions?: "OFF" | "LINKS" | "SAFE";
    motion?: "OFF" | "SAFE";
  } | null;
  summary: Summary;
  sample?: boolean;
};
export type Health = {
  connected: boolean;
  mode?: "embedded" | "remote";
  version?: string;
  workerOnline?: boolean;
  activeJobs?: number;
  browser?: { source?: string; version?: string; sandbox?: boolean; extractionRoot?: string | null; launchProfile?: string; connected?: boolean; persistent?: boolean; supervising?: boolean; launching?: boolean; totalRestarts?: number; lastError?: string | null; transport?: string; lastProbeAt?: number | null; lastProbeOkAt?: number | null; probeFailures?: number; probing?: boolean; keeperPage?: boolean; sessionModel?: string; executionRoots?: { target: string; label: string }[] } | null;
  worker?: { current?: { id: string; name: string } | null; lastError?: string | null } | null;
};
export type Check = { id: string; label: string; ok: boolean; detail: string; level: "ok" | "warn" | "error" };
export type Diagnostics = { checks: Check[]; dataDir: string; mode: string; version: string; node: string; platform: string };
export type BrowserTest = { ok: boolean; source?: string; version?: string; sandbox?: boolean; extractionRoot?: string | null; launchProfile?: string; launchMs?: number; totalMs: number; error?: string; attempts?: { source: string; error: string }[]; reused?: boolean; recovered?: boolean; persistent?: boolean; connected?: boolean };

export class ApiError extends Error {
  constructor(public status: number, message: string) {
    super(message);
  }
}

const statusMessages: Record<number, string> = {
  0: "Network error. Check your connection and try again.",
  403: "This request was blocked. Reload the page and try again.",
  404: "Not found. It may have been deleted.",
  413: "The request is too large.",
  429: "Too many requests at once. Please wait a moment.",
  502: "The capture server is unreachable right now.",
  503: "The service is not ready yet.",
  504: "The server took too long to answer. Try again.",
};

/** JSON API client. Never throws raw JSON parse errors at the user. */
export async function api<T>(path: string, body?: unknown): Promise<T> {
  let res: Response;
  try {
    res = await fetch("/api/engine/" + path, {
      method: body === undefined ? "GET" : "POST",
      headers: body === undefined ? undefined : { "Content-Type": "application/json" },
      body: body === undefined ? undefined : JSON.stringify(body),
      cache: "no-store",
      credentials: "same-origin",
    });
  } catch {
    throw new ApiError(0, statusMessages[0]);
  }
  const text = await res.text();
  let data: Record<string, unknown> = {};
  try {
    data = text ? JSON.parse(text) : {};
  } catch {
    data = {};
  }
  if (res.status === 401 && typeof window !== "undefined") {
    // Full navigation on purpose: drops all in-memory state of the signed-out session.
    // eslint-disable-next-line @next/next/no-location-assign-relative-destination
    window.location.assign("/login?expired=1");
  }
  if (!res.ok) throw new ApiError(res.status, (data.error as string) || statusMessages[res.status] || `Request failed (HTTP ${res.status}).`);
  return data as T;
}

/** Older capture servers (v1) did not send a summary; derive it so the UI never breaks. */
export function withSummary(p: Project): Project {
  if (p.summary) return p;
  const count = (s: Severity) => p.issues.filter(i => (i.severity || "warning") === s).length;
  return {
    ...p,
    issues: p.issues.map(i => ({ ...i, severity: i.severity || "warning" })),
    summary: {
      pagesTotal: p.pages.length,
      pagesSelected: p.pages.filter(x => x.selected && x.status !== "excluded").length,
      pagesCaptured: p.pages.filter(x => x.status === "captured").length,
      pagesFailed: p.pages.filter(x => x.status === "failed").length,
      assetsSaved: p.assets.filter(a => a.status === "downloaded").length,
      assetsFailed: p.assets.filter(a => a.status === "failed").length,
      bytes: p.assets.reduce((n, a) => n + (a.size || 0), 0),
      issues: { error: count("error"), warning: count("warning"), info: count("info") },
      comparisons: p.comparisons.length,
      maxDifference: p.comparisons.reduce((m, c) => Math.max(m, c.difference || 0), 0),
      stage: p.stage,
      activity: p.activity,
      progress: p.progress || null,
      finishedAt: p.finishedAt || null,
      root: p.root || null,
      viewports: p.settings?.viewports || [],
    },
  };
}

export const fileURL = (p: Pick<Project, "id" | "sample">, name: string) => (p.sample ? "/sample/" + name : `/api/engine/projects/${p.id}/file?name=${encodeURIComponent(name)}`);

export const isActive = (s: string) => s === "queued" || s === "running";
export const isReady = (s: string) => s === "ready" || s === "ready_with_warnings";

export const statusMeta: Record<string, { label: string; tone: "neutral" | "success" | "warning" | "danger" | "info" | "brand"; live?: boolean }> = {
  queued: { label: "Queued", tone: "info", live: true },
  running: { label: "In progress", tone: "info", live: true },
  review: { label: "Needs review", tone: "warning" },
  ready: { label: "Ready", tone: "success" },
  ready_with_warnings: { label: "Ready · review", tone: "success" },
  failed: { label: "Failed", tone: "danger" },
  cancelled: { label: "Cancelled", tone: "neutral" },
  discovered: { label: "Discovered", tone: "neutral" },
  captured: { label: "Captured", tone: "success" },
  excluded: { label: "Excluded", tone: "neutral" },
  downloaded: { label: "Saved", tone: "success" },
};

export const STAGES = [
  { id: "discovering", label: "Discover" },
  { id: "review", label: "Review" },
  { id: "capturing", label: "Capture" },
  { id: "downloading", label: "Localise" },
  { id: "validating", label: "Verify" },
  { id: "building", label: "Package" },
] as const;

const stageOrder: Record<string, number> = { queued: -1, discovering: 0, review: 1, capturing: 2, downloading: 3, rewriting: 3, validating: 4, building: 5, ready: 6, ready_with_warnings: 6 };
export const stageIndex = (stage: string) => stageOrder[stage] ?? -1;

/** Overall progress estimate 0–100 from stage + per-stage counters. */
export function progressOf(p: { status: string; stage: string; progress?: { done: number; total: number } | null }) {
  if (isReady(p.status)) return 100;
  const within = p.progress && p.progress.total ? p.progress.done / p.progress.total : 0.3;
  const spans: Record<string, [number, number]> = { queued: [0, 2], discovering: [2, 22], review: [22, 24], capturing: [24, 70], downloading: [70, 78], rewriting: [78, 84], validating: [84, 96], building: [96, 99] };
  const [a, b] = spans[p.stage] || [0, 2];
  return Math.round(a + (b - a) * Math.min(1, within));
}

export function bytes(n: number) {
  if (!n) return "0 B";
  if (n >= 1073741824) return (n / 1073741824).toFixed(1) + " GB";
  if (n >= 1048576) return (n / 1048576).toFixed(1) + " MB";
  if (n >= 1024) return Math.round(n / 1024) + " KB";
  return n + " B";
}

export function host(url: string) {
  try {
    return new URL(url).hostname.replace(/^www\./, "");
  } catch {
    return url;
  }
}

export function pathOf(url: string) {
  try {
    const u = new URL(url);
    return (u.pathname + u.search) || "/";
  } catch {
    return url;
  }
}

const rtf = typeof Intl !== "undefined" ? new Intl.RelativeTimeFormat("en", { numeric: "auto" }) : null;
export function ago(ts: number | null | undefined) {
  if (!ts) return "—";
  const s = Math.round((ts - Date.now()) / 1000);
  const abs = Math.abs(s);
  if (!rtf) return new Date(ts).toLocaleString();
  if (abs < 45) return "just now";
  if (abs < 3600) return rtf.format(Math.round(s / 60), "minute");
  if (abs < 86400) return rtf.format(Math.round(s / 3600), "hour");
  if (abs < 604800) return rtf.format(Math.round(s / 86400), "day");
  return new Date(ts).toLocaleDateString(undefined, { month: "short", day: "numeric", year: "numeric" });
}

export function duration(ms: number) {
  const m = Math.max(0, Math.round(ms / 60000));
  if (m < 1) return "under a minute";
  if (m < 60) return `${m} min`;
  return `${Math.floor(m / 60)} h ${m % 60} min`;
}

/** Stable, pleasant avatar colour per host. */
export function hueOf(text: string) {
  let h = 0;
  for (const ch of text) h = (h * 31 + ch.charCodeAt(0)) % 360;
  return `hsl(${h} 52% 42%)`;
}

export function plural(n: number, word: string, many = word + "s") {
  return `${n.toLocaleString()} ${n === 1 ? word : many}`;
}
