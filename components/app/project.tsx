"use client";

import * as React from "react";
import { Tabs as TabsPrimitive } from "radix-ui";
import { ArrowLeft, ArrowRight, BookOpen, Boxes, ChevronDown, CircleCheck, Columns2, Copy, Download, ExternalLink, FileCode2, FileJson, FlaskConical, Layers, Monitor, MoreHorizontal, PackageOpen, Pencil, RotateCcw, ScanEye, Smartphone, Tablet, Trash2, TriangleAlert, XCircle } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Checkbox, Segmented, Select, Skeleton, Slider } from "@/components/ui/controls";
import { Menu, MenuContent, MenuItem, MenuSeparator, MenuTrigger } from "@/components/ui/overlays";
import { Alert, Badge, Empty } from "@/components/ui/misc";
import { ProgressLine, SearchInput, SiteAvatar, StageStepper, StatusBadge, severityIcon } from "./bits";
import { bytes, duration, fileURL, host, isActive, isReady, pathOf, plural, type Asset, type Issue, type Project, type Severity, type Viewport } from "@/lib/sitemirror";
import { cn } from "@/lib/utils";
import { useNow } from "@/lib/hooks";

export type DetailActions = {
  back: () => void;
  cancel: (p: Project) => Promise<void>;
  retry: (p: Project) => Promise<void>;
  again: (p: Project) => Promise<void>;
  remove: (p: Project) => void;
  rename: (p: Project) => void;
  capture: (p: Project, pages: string[]) => Promise<void>;
};

const TABS = ["overview", "pages", "assets", "preview", "compare", "issues", "downloads"] as const;
type Tab = (typeof TABS)[number];
const TAB_LABEL: Record<Tab, string> = { overview: "Overview", pages: "Pages", assets: "Assets", preview: "Preview", compare: "Compare", issues: "Issues", downloads: "Downloads" };

export function ProjectDetail({ project: p, tab, setTab, actions, busy }: { project: Project; tab: string | undefined; setTab: (t: string) => void; actions: DetailActions; busy: string | null }) {
  const current: Tab = (TABS as readonly string[]).includes(tab || "") ? (tab as Tab) : p.status === "review" ? "pages" : "overview";
  const active = isActive(p.status);
  const ready = isReady(p.status);
  const s = p.summary;
  const problems = s.issues.error + s.issues.warning;

  return (
    <>
      <button className="back-link" onClick={actions.back}>
        <ArrowLeft aria-hidden /> {p.sample ? "Back to overview" : "All projects"}
      </button>
      <div className="detail-head">
        <div className="detail-title">
          <SiteAvatar url={p.url} />
          <div style={{ minWidth: 0 }}>
            <div className="row-wrap">
              <h1 className="truncate">{p.name}</h1>
              <StatusBadge status={p.status} />
            </div>
            <a className="detail-url" href={p.root || p.url} target="_blank" rel="noopener noreferrer">
              {(p.root || p.url).replace(/^https?:\/\//, "").replace(/\/$/, "")}
              <ExternalLink aria-hidden />
            </a>
          </div>
        </div>
        {!p.sample && (
          <div className="page-actions">
            {active && (
              <Button variant="secondary" loading={busy === "cancel"} onClick={() => actions.cancel(p)}>
                <XCircle aria-hidden /> Cancel
              </Button>
            )}
            {["failed", "cancelled", "ready_with_warnings"].includes(p.status) && (
              <Button variant="secondary" loading={busy === "retry"} onClick={() => actions.retry(p)}>
                <RotateCcw aria-hidden /> Retry
              </Button>
            )}
            {p.status === "review" && (
              <Button variant="primary" onClick={() => setTab("pages")}>
                Choose pages <ArrowRight aria-hidden />
              </Button>
            )}
            {ready && (
              <Button variant="primary" asChild>
                <a href={fileURL(p, "frontend.zip")} download>
                  <Download aria-hidden /> Download ZIP
                </a>
              </Button>
            )}
            <Menu>
              <MenuTrigger asChild>
                <Button variant="secondary" icon aria-label="More actions">
                  <MoreHorizontal />
                </Button>
              </MenuTrigger>
              <MenuContent>
                <MenuItem onSelect={() => actions.rename(p)}>
                  <Pencil aria-hidden /> Rename
                </MenuItem>
                <MenuItem onSelect={() => actions.again(p)}>
                  <Copy aria-hidden /> Capture again
                </MenuItem>
                <MenuSeparator />
                <MenuItem danger onSelect={() => actions.remove(p)}>
                  <Trash2 aria-hidden /> Delete project
                </MenuItem>
              </MenuContent>
            </Menu>
          </div>
        )}
      </div>

      {p.sample && (
        <Alert tone="brand" icon={<FlaskConical aria-hidden />}>
          <strong>Sample capture.</strong> A real capture of a controlled test site, shown separately from your projects. Everything here — comparisons, issues and the ZIP — is actual output.
        </Alert>
      )}

      <TabsPrimitive.Root value={current} onValueChange={setTab} style={{ marginTop: p.sample ? 18 : 0 }}>
        <TabsPrimitive.List className="tabs-list" aria-label="Project sections">
          {TABS.map(t => (
            <TabsPrimitive.Trigger key={t} value={t} className="tabs-trigger">
              {TAB_LABEL[t]}
              {t === "pages" && s.pagesTotal > 0 && <span className="count">{s.pagesTotal}</span>}
              {t === "assets" && s.assetsSaved > 0 && <span className="count">{s.assetsSaved}</span>}
              {t === "issues" && p.issues.length > 0 && <span className={cn("count", s.issues.error ? "tone-danger" : s.issues.warning ? "tone-warning" : "")}>{problems || p.issues.length}</span>}
            </TabsPrimitive.Trigger>
          ))}
        </TabsPrimitive.List>
        <TabsPrimitive.Content value="overview" className="tabs-content">
          <OverviewTab p={p} setTab={setTab} />
        </TabsPrimitive.Content>
        <TabsPrimitive.Content value="pages" className="tabs-content">
          <PagesTab p={p} onCapture={pages => actions.capture(p, pages)} busy={busy === "capture"} />
        </TabsPrimitive.Content>
        <TabsPrimitive.Content value="assets" className="tabs-content">
          <AssetsTab p={p} />
        </TabsPrimitive.Content>
        <TabsPrimitive.Content value="preview" className="tabs-content">
          <PreviewTab p={p} />
        </TabsPrimitive.Content>
        <TabsPrimitive.Content value="compare" className="tabs-content">
          <CompareTab p={p} />
        </TabsPrimitive.Content>
        <TabsPrimitive.Content value="issues" className="tabs-content">
          <IssuesTab p={p} />
        </TabsPrimitive.Content>
        <TabsPrimitive.Content value="downloads" className="tabs-content">
          <DownloadsTab p={p} />
        </TabsPrimitive.Content>
      </TabsPrimitive.Root>
    </>
  );
}

export function ProjectSkeleton({ onBack, error }: { onBack: () => void; error?: string }) {
  return (
    <>
      <button className="back-link" onClick={onBack}>
        <ArrowLeft aria-hidden /> All projects
      </button>
      {error ? (
        <div className="card">
          <Empty icon={<TriangleAlert />} title="This project could not be opened" action={<Button variant="secondary" onClick={onBack}>Back to projects</Button>}>
            {error}
          </Empty>
        </div>
      ) : (
        <div className="stack">
          <div className="row" style={{ gap: 14 }}>
            <Skeleton style={{ width: 46, height: 46, borderRadius: 12 }} />
            <div className="stack-sm grow">
              <Skeleton style={{ width: 220, height: 22 }} />
              <Skeleton style={{ width: 160, height: 13 }} />
            </div>
          </div>
          <Skeleton style={{ height: 42 }} />
          <Skeleton style={{ height: 260, borderRadius: 14 }} />
        </div>
      )}
    </>
  );
}

/* ------------------------------------------------------------------ Overview */
function OverviewTab({ p, setTab }: { p: Project; setTab: (t: string) => void }) {
  const now = useNow(15000);
  const s = p.summary;
  const active = isActive(p.status);
  const settings = p.settings;
  const heading = active ? "Capture in progress" : p.status === "review" ? "Discovery finished — choose your pages" : p.status === "failed" ? "This capture stopped" : p.status === "cancelled" ? "Capture cancelled" : "Capture complete";
  return (
    <div className="detail-grid">
      <div className="stack">
        <section className="card card-body stack">
          <div className="row" style={{ justifyContent: "space-between", alignItems: "flex-start" }}>
            <div>
              <h2 className="card-title">{heading}</h2>
              <p className="card-desc" aria-live="polite">{p.activity}</p>
            </div>
            {active && s.progress && <span className="subtle num" style={{ fontSize: 12.5 }}>{s.progress.done}/{s.progress.total}</span>}
          </div>
          {(active || p.status === "review" || isReady(p.status)) && <StageStepper stage={p.stage} status={p.status} />}
          {active && <ProgressLine p={p} />}
          {p.status === "failed" && (
            <Alert tone="danger" icon={<TriangleAlert aria-hidden />} action={<Button variant="secondary" size="sm" onClick={() => setTab("issues")}>View issues</Button>}>
              {p.activity || "The capture stopped with an error."} Retry resumes from saved checkpoints.
            </Alert>
          )}
          <div className="metrics">
            <div className="metric">
              <div className="metric-value num">
                {s.pagesCaptured}
                <small> / {s.pagesSelected || s.pagesTotal}</small>
              </div>
              <div className="metric-label">Pages captured</div>
            </div>
            <div className="metric">
              <div className="metric-value num">{s.assetsSaved}</div>
              <div className="metric-label">Assets · {bytes(s.bytes)}</div>
            </div>
            <div className="metric">
              <div className="metric-value num">{s.comparisons}</div>
              <div className="metric-label">Visual checks</div>
            </div>
            <div className="metric">
              <div className="metric-value num" style={{ color: s.issues.error ? "var(--danger)" : s.issues.warning ? "var(--warning)" : undefined }}>{s.issues.error + s.issues.warning}</div>
              <div className="metric-label">To review · {s.issues.info} notes</div>
            </div>
          </div>
          {p.discoveryNote && <p className="field-hint">{p.discoveryNote}</p>}
          {isReady(p.status) && (
            <div className="row-wrap">
              <Button variant="primary" asChild>
                <a href={fileURL(p, "frontend.zip")} download>
                  <Download aria-hidden /> Download ZIP
                </a>
              </Button>
              {p.previewUrl && (
                <Button variant="secondary" onClick={() => setTab("preview")}>
                  <ScanEye aria-hidden /> Preview
                </Button>
              )}
              <Button variant="secondary" onClick={() => setTab("compare")}>
                <Columns2 aria-hidden /> Compare
              </Button>
            </div>
          )}
        </section>
        {isReady(p.status) && s.comparisons > 0 && (
          <section className="card card-body">
            <h2 className="card-title">Visual match</h2>
            <p className="card-desc">Lowest viewport pixel-match across captured pages. Moving video/canvas pixels are excluded from the pixel score and checked structurally instead.</p>
            <div className="row" style={{ marginTop: 14, gap: 14 }}>
              <div className="stat-value num" style={{ margin: 0 }}>{Math.max(0, 100 - s.maxDifference).toFixed(s.maxDifference ? 1 : 0)}%</div>
              <Badge tone={s.maxDifference <= 1 ? "success" : s.maxDifference <= 5 ? "warning" : "danger"}>{s.maxDifference <= 1 ? "Pixel-close" : s.maxDifference <= 5 ? "Minor differences" : "Review differences"}</Badge>
            </div>
          </section>
        )}
      </div>
      <aside className="card card-body">
        <h2 className="card-title" style={{ marginBottom: 14 }}>Details</h2>
        <dl className="dl">
          <dt>Started</dt>
          <dd>{new Date(p.createdAt).toLocaleString()}</dd>
          <dt>{p.finishedAt ? "Finished" : "Last update"}</dt>
          <dd>{new Date(p.finishedAt || p.updatedAt).toLocaleString()}</dd>
          <dt>Duration</dt>
          <dd>{duration((p.finishedAt || now) - p.createdAt)}</dd>
          {p.root && p.root !== p.url && (
            <>
              <dt>Entered as</dt>
              <dd className="mono" style={{ fontSize: 12 }}>{p.url}</dd>
            </>
          )}
          <dt>Scope</dt>
          <dd>{settings.mode === "single" ? "Single page" : `Up to ${settings.maxPages} pages · depth ${settings.depth}`}</dd>
          <dt>Screens</dt>
          <dd>{settings.viewports.map(v => `${v} ${settings.dimensions?.[v]?.width ?? ""}`.trim()).join(", ")}</dd>
          <dt>Scripts</dt>
          <dd>{settings.scripts === "safe" ? "Safe static snapshot" : settings.scripts === "adaptive" ? "Adaptive fidelity" : "Scripts preserved"}</dd>
          {(settings.include?.length > 0 || settings.exclude?.length > 0) && (
            <>
              <dt>Path filters</dt>
              <dd className="mono" style={{ fontSize: 12 }}>
                {settings.include?.length ? `+ ${settings.include.join(", ")}` : ""} {settings.exclude?.length ? `− ${settings.exclude.join(", ")}` : ""}
              </dd>
            </>
          )}
          {p.browser && (
            <>
              <dt>Browser</dt>
              <dd>Chromium {p.browser.version?.split(".")[0]}</dd>
            </>
          )}
        </dl>
      </aside>
    </div>
  );
}

/* ------------------------------------------------------------------ Pages */
function PagesTab({ p, onCapture, busy }: { p: Project; onCapture: (pages: string[]) => void; busy: boolean }) {
  const review = p.status === "review" && !p.sample;
  const eligible = React.useMemo(() => p.pages.filter(x => x.status !== "excluded" && x.status !== "failed"), [p.pages]);
  const [selection, setSelection] = React.useState<Set<string>>(() => new Set(p.pages.filter(x => x.selected && x.status !== "excluded").map(x => x.url)));
  const [query, setQuery] = React.useState("");
  const [synced, setSynced] = React.useState(`${p.id}:${p.status}`);
  if (synced !== `${p.id}:${p.status}`) {
    setSynced(`${p.id}:${p.status}`);
    setSelection(new Set(p.pages.filter(x => x.selected && x.status !== "excluded").map(x => x.url)));
  }
  const q = query.trim().toLowerCase();
  const rows = p.pages.filter(x => !q || `${x.url} ${x.title || ""}`.toLowerCase().includes(q));
  const allOn = eligible.length > 0 && eligible.every(x => selection.has(x.url));
  const toggle = (url: string, on: boolean) => setSelection(s => { const n = new Set(s); if (on) n.add(url); else n.delete(url); return n; });

  if (!p.pages.length) {
    return (
      <div className="card">
        <Empty icon={<Layers />} title={isActive(p.status) ? "Discovering pages…" : "No pages found"}>{isActive(p.status) ? "Pages appear here as they are found." : "Check the Issues tab for the reason."}</Empty>
      </div>
    );
  }
  return (
    <div className="stack">
      {review && (
        <Alert tone="info" icon={<CircleCheck aria-hidden />}>
          <strong>{plural(eligible.length, "page")} can be captured.</strong> Untick anything you do not need (tag archives, legal pages…), then start the capture.
        </Alert>
      )}
      <div className="toolbar" style={{ marginBottom: 0 }}>
        <SearchInput value={query} onChange={setQuery} placeholder="Filter pages" />
        {review && (
          <div className="row">
            <Button variant="ghost" size="sm" onClick={() => setSelection(allOn ? new Set() : new Set(eligible.map(x => x.url)))}>
              {allOn ? "Clear selection" : "Select all"}
            </Button>
          </div>
        )}
      </div>
      <div className="table-wrap">
        <table className="table">
          <thead>
            <tr>
              {review && (
                <th className="w-check">
                  <Checkbox checked={allOn ? true : selection.size ? "indeterminate" : false} onCheckedChange={v => setSelection(v === true ? new Set(eligible.map(x => x.url)) : new Set())} aria-label="Select all pages" />
                </th>
              )}
              <th>Page</th>
              <th className="hide-sm">Found via</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody>
            {rows.map(x => (
              <tr key={x.url}>
                {review && (
                  <td className="w-check">
                    <Checkbox disabled={x.status === "excluded" || x.status === "failed"} checked={selection.has(x.url)} onCheckedChange={v => toggle(x.url, v === true)} aria-label={`Include ${pathOf(x.url)}`} />
                  </td>
                )}
                <td>
                  <span className="cell-main">{x.title || pathOf(x.url)}</span>
                  <a className="cell-sub mono" href={x.url} target="_blank" rel="noopener noreferrer">{pathOf(x.url)}</a>
                  {x.path && <span className="cell-sub mono">Local: /{x.path === "index.html" ? "" : x.path.replace(/index\.html$/, "")}</span>}
                  {x.error && <span className={x.status === "excluded" ? "cell-sub" : "cell-error"}>{x.error}</span>}
                </td>
                <td className="hide-sm subtle">{x.source}</td>
                <td>
                  <StatusBadge status={x.status} />
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      {review && (
        <div className="card" style={{ position: "sticky", bottom: 12, padding: "12px 14px", display: "flex", alignItems: "center", gap: 12, boxShadow: "var(--shadow-md)" }}>
          <span className="grow" style={{ fontSize: 13.5 }}>
            <strong className="num">{selection.size}</strong> of {eligible.length} pages selected
          </span>
          <Button variant="primary" disabled={!selection.size} loading={busy} onClick={() => onCapture([...selection])}>
            Capture {plural(selection.size, "page")} <ArrowRight aria-hidden />
          </Button>
        </div>
      )}
    </div>
  );
}

/* ------------------------------------------------------------------ Assets */
const ASSET_KINDS: { id: string; label: string; test: (a: Asset) => boolean }[] = [
  { id: "all", label: "All", test: () => true },
  { id: "css", label: "Styles", test: a => !!a.type?.includes("css") },
  { id: "img", label: "Images", test: a => !!a.type?.startsWith("image") },
  { id: "font", label: "Fonts", test: a => /font|woff|ttf|otf/.test(a.type || "") },
  { id: "js", label: "Scripts", test: a => /javascript/.test(a.type || "") },
  { id: "failed", label: "Failed", test: a => a.status === "failed" },
];
function AssetsTab({ p }: { p: Project }) {
  const [kind, setKind] = React.useState("all");
  const [query, setQuery] = React.useState("");
  const [limit, setLimit] = React.useState(200);
  const q = query.trim().toLowerCase();
  const test = ASSET_KINDS.find(k => k.id === kind)!.test;
  const rows = p.assets.filter(a => test(a) && (!q || `${a.url} ${a.type} ${a.path}`.toLowerCase().includes(q)));
  if (!p.assets.length) return <div className="card"><Empty icon={<PackageOpen />} title="No assets yet">Images, stylesheets and fonts appear here as they are saved.</Empty></div>;
  return (
    <div className="stack">
      <div className="toolbar" style={{ marginBottom: 0 }}>
        <div className="chips" role="group" aria-label="Filter assets">
          {ASSET_KINDS.map(k => {
            const n = p.assets.filter(k.test).length;
            if (k.id !== "all" && !n) return null;
            return (
              <button key={k.id} className="chip" aria-pressed={kind === k.id} onClick={() => setKind(k.id)}>
                {k.label} <span className="count">{n}</span>
              </button>
            );
          })}
        </div>
        <SearchInput value={query} onChange={setQuery} placeholder="Search assets" />
      </div>
      <div className="table-wrap">
        <table className="table">
          <thead>
            <tr>
              <th>Resource</th>
              <th className="hide-sm">Type</th>
              <th className="right">Size</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody>
            {rows.slice(0, limit).map(a => (
              <tr key={a.url}>
                <td style={{ maxWidth: 520 }}>
                  <span className="cell-main mono break" style={{ fontSize: 12.5 }}>{a.path || pathOf(a.url)}</span>
                  <span className="cell-sub">{a.url}</span>
                  {a.error && <span className="cell-error">{a.error}</span>}
                </td>
                <td className="hide-sm subtle">{a.type || "—"}</td>
                <td className="right num">{a.size ? bytes(a.size) : "—"}</td>
                <td>
                  <StatusBadge status={a.status} />
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      {rows.length > limit && (
        <Button variant="secondary" onClick={() => setLimit(l => l + 200)} style={{ justifySelf: "center" }}>
          Show more ({rows.length - limit} remaining)
        </Button>
      )}
    </div>
  );
}

/* ------------------------------------------------------------------ Preview */
const DEVICE_WIDTH: Record<Viewport, number | "100%"> = { desktop: "100%", tablet: 820, mobile: 400 };
const VIEW_OPTIONS = [
  { value: "desktop" as Viewport, label: "Desktop", icon: <Monitor aria-hidden /> },
  { value: "tablet" as Viewport, label: "Tablet", icon: <Tablet aria-hidden /> },
  { value: "mobile" as Viewport, label: "Mobile", icon: <Smartphone aria-hidden /> },
];
function PreviewTab({ p }: { p: Project }) {
  const [view, setView] = React.useState<Viewport>("desktop");
  const pages = p.pages.filter(x => x.status === "captured" && x.path);
  const [page, setPage] = React.useState(pages[0]?.path || "index.html");
  if (!p.previewUrl) {
    return (
      <div className="card">
        <Empty icon={<ScanEye />} title={p.sample ? "Live preview is not included in the sample" : "Preview becomes available when the export is built"}>
          {p.sample ? "Open the Compare tab for the verified screenshots, or download the ZIP to run the sample locally." : "It shows the exported site exactly as it will run from the ZIP."}
        </Empty>
      </div>
    );
  }
  const base = p.previewUrl.replace(/index\.html$/, "");
  const cleanPage = page === "index.html" ? "" : page.replace(/index\.html$/, "");
  const src = base + cleanPage;
  return (
    <div className="stack">
      <div className="compare-controls" style={{ marginBottom: 0 }}>
        <Segmented label="Preview screen size" value={view} onChange={setView} options={VIEW_OPTIONS} />
        {pages.length > 1 && <Select label="Page" value={page} onChange={setPage} options={pages.map(x => ({ value: x.path!, label: x.title || pathOf(x.url) }))} className="grow" />}
        <Button variant="secondary" asChild className="ml-auto">
          <a href={src} target="_blank" rel="noopener noreferrer">
            <ExternalLink aria-hidden /> Open in new tab
          </a>
        </Button>
      </div>
      <div className="preview-stage">
        <div className="device" style={{ width: DEVICE_WIDTH[view] }}>
          <div className="device-bar" aria-hidden>
            <i />
            <i />
            <i />
            <span className="truncate">{host(p.root || p.url)}/{cleanPage}</span>
          </div>
          <iframe key={src} title={`Preview of ${p.name}`} src={src} sandbox="allow-scripts" referrerPolicy="no-referrer" loading="lazy" />
        </div>
      </div>
      <p className="field-hint">The preview runs in an isolated sandbox. Forms and requests to other websites are blocked, exactly as in the downloaded export.</p>
    </div>
  );
}

/* ------------------------------------------------------------------ Compare */
function CompareTab({ p }: { p: Project }) {
  const pagesWith = [...new Set(p.comparisons.map(c => c.page))];
  const [page, setPage] = React.useState(pagesWith[0] || "");
  const views = [...new Set(p.comparisons.filter(c => c.page === page).map(c => c.viewport))];
  const [view, setView] = React.useState<Viewport>(views[0] || "desktop");
  const states = p.comparisons.filter(c => c.page === page && c.viewport === view).map(c => c.state);
  const [state, setState] = React.useState("default");
  const [mode, setMode] = React.useState<"side" | "overlay" | "diff">("side");
  const [opacity, setOpacity] = React.useState(50);
  const c = p.comparisons.find(x => x.page === page && x.viewport === view && x.state === state) || p.comparisons.find(x => x.page === page && x.viewport === view);

  if (!p.comparisons.length) {
    return (
      <div className="card">
        <Empty icon={<Columns2 />} title="No comparisons yet">{isActive(p.status) ? "Comparisons are created in the Verify stage." : "Comparisons are created after pages are captured and the export is built."}</Empty>
      </div>
    );
  }
  const tone = !c ? "neutral" : c.difference <= 1 ? "success" : c.difference <= 5 ? "warning" : "danger";
  return (
    <div className="stack">
      <div className="compare-controls" style={{ marginBottom: 0 }}>
        {pagesWith.length > 1 && <Select label="Page" value={page} onChange={v => { setPage(v); setState("default"); }} options={pagesWith.map(x => ({ value: x, label: pathOf(x) }))} />}
        <Segmented label="Screen size" value={view} onChange={v => { setView(v); setState("default"); }} options={VIEW_OPTIONS.filter(o => views.includes(o.value))} />
        {states.length > 1 && <Select label="State" value={c?.state || "default"} onChange={setState} options={states.map(s => ({ value: s, label: s === "default" ? "Default state" : `Interaction ${Number(s.split("-")[1]) + 1}` }))} />}
        <div className="ml-auto">
          <Segmented label="Comparison mode" value={mode} onChange={setMode} options={[{ value: "side", label: "Side by side" }, { value: "overlay", label: "Overlay" }, { value: "diff", label: "Difference" }]} />
        </div>
      </div>
      {c ? (
        <>
          {mode === "side" && (
            <div className="compare-pair">
              <figure className="shot">
                <figcaption>Original website</figcaption>
                {/* eslint-disable-next-line @next/next/no-img-element */}
                <img src={fileURL(p, c.source)} alt={`Original ${pathOf(c.page)} at ${c.viewport}`} loading="lazy" />
              </figure>
              <figure className="shot">
                <figcaption>
                  Exported project <Badge tone={tone}>{c.difference}% different</Badge>
                </figcaption>
                {/* eslint-disable-next-line @next/next/no-img-element */}
                <img src={fileURL(p, c.exported)} alt={`Export of ${pathOf(c.page)} at ${c.viewport}`} loading="lazy" />
              </figure>
            </div>
          )}
          {mode === "overlay" && (
            <>
              <div className="row" style={{ gap: 16, maxWidth: 420 }}>
                <span className="subtle" style={{ fontSize: 12.5, whiteSpace: "nowrap" }}>Original</span>
                <Slider aria-label="Export overlay opacity" value={[opacity]} onValueChange={v => setOpacity(v[0])} max={100} step={1} />
                <span className="subtle" style={{ fontSize: 12.5, whiteSpace: "nowrap" }}>Export {opacity}%</span>
              </div>
              <div className="overlay-stack" style={{ maxWidth: c.viewport === "desktop" ? "100%" : 520 }}>
                {/* eslint-disable-next-line @next/next/no-img-element */}
                <img src={fileURL(p, c.source)} alt="Original screenshot" />
                {/* eslint-disable-next-line @next/next/no-img-element */}
                <img src={fileURL(p, c.exported)} alt="Export screenshot overlay" style={{ opacity: opacity / 100 }} />
              </div>
            </>
          )}
          {mode === "diff" && (
            <figure className="shot" style={{ maxWidth: c.viewport === "desktop" ? "100%" : 520 }}>
              <figcaption>
                Pixel difference (red = changed) <Badge tone={tone}>{c.difference}%</Badge>
              </figcaption>
              {/* eslint-disable-next-line @next/next/no-img-element */}
              <img src={fileURL(p, c.diff)} alt="Pixel difference" />
            </figure>
          )}
          <div className="findings">
            <Badge tone={c.overflow ? "warning" : "success"}>{c.overflow ? "Horizontal overflow" : "No horizontal overflow"}</Badge>
            <Badge tone={c.missingText.length ? "warning" : "success"}>{c.missingText.length ? `${c.missingText.length} text blocks differ` : "All text present"}</Badge>
            <Badge tone={c.consoleErrors.length ? "warning" : "success"}>{c.consoleErrors.length ? `${c.consoleErrors.length} load errors` : "No load errors"}</Badge>
          </div>
          <p className="field-hint">Screenshots cover the first screen at identical size and scale. Animations are paused and moving video/canvas pixels are masked for the pixel score; media/hero structure and full-page height are checked separately. Always click through the preview too.</p>
        </>
      ) : (
        <div className="card"><Empty icon={<Columns2 />} title="No comparison for this combination" /></div>
      )}
    </div>
  );
}

/* ------------------------------------------------------------------ Issues */
const SEV_LABEL: Record<Severity, string> = { error: "Errors", warning: "Warnings", info: "Notes" };
const TYPE_LABEL: Record<string, string> = { page: "Pages", job: "Job", restriction: "Crawl rules", asset: "Assets", visual: "Visual differences", content: "Content differences", media: "Media & hero fidelity", layout: "Layout", remote: "Embeds & external resources", verification: "Verification", css: "Stylesheets", interaction: "Interactive elements", link: "Links", script: "Scripts", seo: "SEO", form: "Forms", console: "Browser console", request: "Blocked requests", discovery: "Discovery" };
function IssuesTab({ p }: { p: Project }) {
  const [sev, setSev] = React.useState<"review" | "all" | Severity>("review");
  const [query, setQuery] = React.useState("");
  const q = query.trim().toLowerCase();
  const list = p.issues.filter(i => (sev === "all" || (sev === "review" ? (i.severity || "warning") !== "info" : (i.severity || "warning") === sev)) && (!q || `${i.type} ${i.message} ${i.url}`.toLowerCase().includes(q)));
  const groups = new Map<string, Issue[]>();
  for (const i of list) {
    const key = `${i.severity || "warning"}:${i.type}`;
    groups.set(key, [...(groups.get(key) || []), i]);
  }
  const order: Severity[] = ["error", "warning", "info"];
  const sorted = [...groups.entries()].sort((a, b) => order.indexOf(a[0].split(":")[0] as Severity) - order.indexOf(b[0].split(":")[0] as Severity) || b[1].length - a[1].length);
  if (!p.issues.length) {
    return <div className="card"><Empty icon={<CircleCheck />} title={isActive(p.status) ? "Nothing reported yet" : "Nothing to review"}>{isActive(p.status) ? "Warnings and notes appear here as the capture runs." : "No warnings or notes were recorded for this capture."}</Empty></div>;
  }
  return (
    <div className="stack">
      <div className="toolbar" style={{ marginBottom: 0 }}>
        <div className="chips" role="group" aria-label="Filter by severity">
          <button className="chip" aria-pressed={sev === "review"} onClick={() => setSev("review")}>To review <span className="count">{p.summary.issues.error + p.summary.issues.warning}</span></button>
          <button className="chip" aria-pressed={sev === "all"} onClick={() => setSev("all")}>All <span className="count">{p.issues.length}</span></button>
          {order.map(s => {
            const n = p.summary.issues[s];
            return n ? (
              <button key={s} className="chip" aria-pressed={sev === s} onClick={() => setSev(s)}>
                {SEV_LABEL[s]} <span className="count">{n}</span>
              </button>
            ) : null;
          })}
        </div>
        <SearchInput value={query} onChange={setQuery} placeholder="Search issues" />
      </div>
      <p className="field-hint"><strong>{p.summary.issues.error + p.summary.issues.warning} item{p.summary.issues.error + p.summary.issues.warning === 1 ? "" : "s"} need review.</strong> {p.summary.issues.info} note{p.summary.issues.info === 1 ? " is" : "s are"} informational and do not mean the capture failed.</p>
      <div>
        {sorted.map(([key, items], idx) => {
          const [s, type] = key.split(":") as [Severity, string];
          return (
            <details className="issue-group" key={key} open={idx < 3 && s !== "info"}>
              <summary>
                {severityIcon[s]}
                {TYPE_LABEL[type] || type}
                <span className="count">{items.length}</span>
                <ChevronDown className="chev" aria-hidden />
              </summary>
              {items.slice(0, 100).map((i, n) => (
                <div className="issue-item" key={n}>
                  {severityIcon[s]}
                  <div style={{ minWidth: 0 }}>
                    <div>{i.message}</div>
                    {i.url && <span className="issue-url">{i.url}</span>}
                  </div>
                </div>
              ))}
              {items.length > 100 && <div className="issue-item subtle" style={{ gridTemplateColumns: "1fr" }}>…and {items.length - 100} more in capture-report.json</div>}
            </details>
          );
        })}
      </div>
    </div>
  );
}

/* ------------------------------------------------------------------ Downloads */
function DownloadsTab({ p }: { p: Project }) {
  if (!isReady(p.status)) {
    return <div className="card"><Empty icon={<Download />} title="Downloads appear when the export is built">{isActive(p.status) ? "The capture is still running." : "Finish or retry the capture to build the export."}</Empty></div>;
  }

  const figmaReady = p.figma?.status === "ready" || p.figma?.status === "ready_with_warnings";
  const figmaPluginReady = p.figma?.pluginReady ?? p.summary.figma?.pluginReady ?? false;
  const primary = [
    { file: "frontend.zip", title: "HTML/CSS website ZIP", desc: "Clean deployable frontend only - readable HTML, CSS, local JavaScript and referenced assets", icon: PackageOpen, className: "frontend" },
    ...(figmaReady ? [
      { file: "figma-package.zip", title: "Figma import package", desc: `${figmaPluginReady ? "Ready offline importer" : "SMFIG + one-time importer setup kit"} - ${p.figma?.screens || p.summary.figma?.screens || 0} responsive/state screen${(p.figma?.screens || p.summary.figma?.screens || 0) === 1 ? "" : "s"}`, icon: Boxes, className: "" },
    ] : []),
  ];
  const technical = [
    ...(figmaReady ? [
      { file: "figma-import-guide.md", title: "Figma import guide", desc: figmaPluginReady ? "Exact steps to install the ready importer and load design.smfig" : "One-time Figma plugin-ID setup steps; SMFIG is not a native .fig upload", icon: BookOpen },
      { file: "design.smfig", title: "SiteMirror design bundle (.smfig)", desc: "Editable SMFIG v2 input for the SiteMirror Figma plugin - not a native .fig file", icon: Boxes },
      { file: "figma-plugin-offline.zip", title: figmaPluginReady ? "Ready Figma importer" : "Figma importer setup kit", desc: figmaPluginReady ? "Manifest already contains your Figma-assigned plugin ID" : "Requires one-time Figma-assigned plugin ID; package contains manifest.template.json", icon: PackageOpen },
      { file: "figma-import-report.json", title: "Figma preflight report", desc: "Nodes, variables, components and fidelity gates", icon: CircleCheck },
      { file: "figma-reimport-base.json", title: "Smart Re-import base", desc: `Three-way merge baseline - revision ${p.figma?.captureRevision || p.summary.figma?.captureRevision || 1}`, icon: FileJson },
      { file: "design.smfig.json", title: "SMFIG debug JSON", desc: "Human-readable neutral design protocol", icon: FileCode2 },
    ] : []),
    { file: "capture-report.json", title: "Capture report", desc: "Warnings, notes and visual comparisons", icon: FileJson },
    { file: "capture-manifest.json", title: "Capture manifest", desc: "Captured pages and observed asset records", icon: FileCode2 },
    { file: "verification-results.json", title: "Verification settings", desc: "Browser, scale and comparison method", icon: CircleCheck },
    { file: "README.md", title: "Setup instructions", desc: "How to run and edit the export", icon: BookOpen },
  ];

  const card = (d: { file: string; title: string; desc: string; icon: React.ComponentType<React.SVGProps<SVGSVGElement>>; className?: string }) => (
    <a key={d.file} href={fileURL(p, d.file)} download className={cn("card interactive download", d.className, d.file === "frontend.zip" && "primary")}>
      <span className={cn("side-icon", d.file === "frontend.zip" && "accent")}><d.icon aria-hidden /></span>
      <span className="grow"><strong>{d.title}</strong><small>{d.desc}</small></span>
      <Download aria-hidden style={{ width: 18, color: "var(--text-3)" }} />
    </a>
  );

  return (
    <div className="stack">
      {!figmaReady && p.figma?.status === "failed" && (
        <Alert tone="warning" icon={<TriangleAlert aria-hidden />}>
          <strong>Figma export did not build.</strong> {p.figma.error || "The capture is usable, but the Figma compiler needs attention."}
        </Alert>
      )}
      {figmaReady && !figmaPluginReady && (
        <Alert tone="warning" icon={<TriangleAlert aria-hidden />}>
          <strong>One-time Figma plugin setup required.</strong> The .smfig bundle is not a native .fig upload. Open the Figma import guide, register the development plugin once, set FIGMA_PLUGIN_ID on Hostinger, then regenerate the package.
        </Alert>
      )}
      <div className="downloads">{primary.map(card)}</div>
      <details className="card artifact-details">
        <summary>Technical files and reports <span className="count">{technical.length}</span><ChevronDown className="chev" aria-hidden /></summary>
        <div className="downloads technical-downloads">{technical.map(card)}</div>
      </details>
      <div className="card card-body">
        <h3 className="card-title">Run the export locally</h3>
        <p className="card-desc" style={{ marginBottom: 12 }}>Unzip, then serve the folder over HTTP. The frontend ZIP no longer contains reports, debug JSON or unused browser assets.</p>
        <pre className="mono" style={{ margin: 0, padding: "12px 14px", borderRadius: 8, background: "var(--surface-2)", border: "1px solid var(--border)", fontSize: 12.5, overflowX: "auto" }}>
          {`cd ${p.name.toLowerCase().replace(/[^a-z0-9]+/g, "-").replace(/^-|-$/g, "") || "capture"}-frontend\nnpx serve .        # or: python3 -m http.server 8080`}
        </pre>
      </div>
    </div>
  );
}

