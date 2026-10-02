"use client";

import * as React from "react";
import { ArrowRight, ArrowUpRight, Boxes, Check, ChevronRight, CircleCheckBig, Copy, FileStack, FlaskConical, FolderOpen, Globe, Image as ImageIcon, Layers, MoreHorizontal, Plus, RotateCcw, ShieldCheck, Stethoscope, Trash2, XCircle } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Skeleton } from "@/components/ui/controls";
import { Menu, MenuContent, MenuItem, MenuSeparator, MenuTrigger } from "@/components/ui/overlays";
import { Empty } from "@/components/ui/misc";
import { ProgressLine, SearchInput, SiteAvatar, Stat, StatusBadge } from "./bits";
import { serviceState } from "./shell";
import { ago, bytes, duration, host, isActive, isReady, plural, type Health, type ProjectSummary } from "@/lib/sitemirror";
import { useNow, type View } from "@/lib/hooks";
import { brand } from "@/lib/brand";

export type RowActions = {
  open: (id: string) => void;
  retry: (p: ProjectSummary) => void;
  cancel: (p: ProjectSummary) => void;
  again: (p: ProjectSummary) => void;
  remove: (p: ProjectSummary) => void;
};

function PageHeader({ eyebrow, title, desc, actions }: { eyebrow?: string; title: string; desc?: React.ReactNode; actions?: React.ReactNode }) {
  return (
    <div className="page-header">
      <div>
        {eyebrow && <div className="eyebrow">{eyebrow}</div>}
        <h1 className="page-title">{title}</h1>
        {desc && <p className="page-desc">{desc}</p>}
      </div>
      {actions && <div className="page-actions">{actions}</div>}
    </div>
  );
}
export { PageHeader };

function RowMenu({ p, actions }: { p: ProjectSummary; actions: RowActions }) {
  return (
    <Menu>
      <MenuTrigger asChild>
        <Button variant="ghost" size="sm" icon aria-label={`Actions for ${p.name}`}>
          <MoreHorizontal />
        </Button>
      </MenuTrigger>
      <MenuContent>
        <MenuItem onSelect={() => actions.open(p.id)}>
          <FolderOpen aria-hidden /> Open
        </MenuItem>
        {isActive(p.status) && (
          <MenuItem onSelect={() => actions.cancel(p)}>
            <XCircle aria-hidden /> Cancel capture
          </MenuItem>
        )}
        {["failed", "cancelled", "ready_with_warnings"].includes(p.status) && (
          <MenuItem onSelect={() => actions.retry(p)}>
            <RotateCcw aria-hidden /> Retry from checkpoint
          </MenuItem>
        )}
        <MenuItem onSelect={() => actions.again(p)}>
          <Copy aria-hidden /> Capture again
        </MenuItem>
        <MenuSeparator />
        <MenuItem danger onSelect={() => actions.remove(p)}>
          <Trash2 aria-hidden /> Delete
        </MenuItem>
      </MenuContent>
    </Menu>
  );
}

export function ProjectRow({ p, actions }: { p: ProjectSummary; actions: RowActions }) {
  const active = isActive(p.status);
  return (
    <div className="project-row">
      <button type="button" className="row-hit" onClick={() => actions.open(p.id)} aria-label={`Open ${p.name}`} />
      <SiteAvatar url={p.url} />
      <div className="grow">
        <div className="project-name truncate">{p.name}</div>
        <div className="project-host truncate">{active ? p.activity || host(p.url) : host(p.root || p.url)}</div>
      </div>
      {active ? (
        <div className="row-progress hide-sm">
          <ProgressLine p={p} />
        </div>
      ) : (
        <div className="project-meta">
          <strong>{plural(p.pagesCaptured, "page")}</strong>
          {ago(p.updatedAt)}
        </div>
      )}
      <StatusBadge status={p.status} />
      <div className="menu-wrap">
        <RowMenu p={p} actions={actions} />
      </div>
    </div>
  );
}

function ListSkeleton({ rows = 3 }: { rows?: number }) {
  return (
    <div className="card list-card">
      {Array.from({ length: rows }, (_, i) => (
        <div className="project-row" key={i} style={{ cursor: "default" }}>
          <Skeleton style={{ width: 38, height: 38, borderRadius: 10 }} />
          <div className="grow stack-sm">
            <Skeleton style={{ width: "40%", height: 14 }} />
            <Skeleton style={{ width: "25%", height: 12 }} />
          </div>
          <Skeleton style={{ width: 70, height: 24, borderRadius: 99 }} />
        </div>
      ))}
    </div>
  );
}

/* ================================================================ Overview */
export function Overview({ projects, loading, health, onNew, go, actions, openSample }: { projects: ProjectSummary[]; loading: boolean; health: Health | null; onNew: (url?: string) => void; go: (v: View) => void; actions: RowActions; openSample: () => void }) {
  const [url, setUrl] = React.useState("");
  const active = projects.filter(p => isActive(p.status));
  const needsReview = projects.filter(p => p.status === "review");
  const ready = projects.filter(p => isReady(p.status));
  const pages = projects.reduce((n, p) => n + p.pagesCaptured, 0);
  const assets = projects.reduce((n, p) => n + p.assetsSaved, 0);
  const size = projects.reduce((n, p) => n + p.bytes, 0);
  const s = serviceState(health, active.length);

  return (
    <>
      <PageHeader eyebrow={`${brand.company} workspace`} title="Capture any website into a working project." desc="Paste an address, choose pages, and get clean HTML, CSS and assets — verified side by side against the original." />

      <section className="hero" aria-labelledby="hero-title">
        <h2 id="hero-title">Start a new capture</h2>
        <p>Works with WordPress, Shopify, Webflow, Wix and hand-coded sites.</p>
        <form
          className="capture-bar"
          onSubmit={e => {
            e.preventDefault();
            onNew(url.trim());
          }}
        >
          <div className="input-group">
            <Globe aria-hidden />
            <input className="input" inputMode="url" spellCheck={false} autoComplete="url" placeholder="example.com" value={url} onChange={e => setUrl(e.target.value)} aria-label="Website address" />
          </div>
          <Button variant="primary" size="lg" type="submit">
            Continue
            <ArrowRight aria-hidden />
          </Button>
        </form>
        <div className="hero-points">
          <span><Check aria-hidden />Local images, fonts &amp; styles</span>
          <span><Check aria-hidden />Desktop, tablet &amp; mobile checks</span>
          <span><Check aria-hidden />Download as a ZIP</span>
        </div>
      </section>

      <div className="stats">
        <Stat label="Projects" value={projects.length.toLocaleString()} icon={<Layers aria-hidden />} foot={needsReview.length ? `${needsReview.length} waiting for your review` : "In this workspace"} loading={loading} />
        <Stat label="Pages captured" value={pages.toLocaleString()} icon={<FileStack aria-hidden />} foot="Across all projects" loading={loading} />
        <Stat label="Assets saved" value={assets.toLocaleString()} icon={<ImageIcon aria-hidden />} foot={`${bytes(size)} stored locally`} loading={loading} />
        <Stat label="Ready exports" value={ready.length.toLocaleString()} icon={<CircleCheckBig aria-hidden />} foot={active.length ? `${active.length} capture${active.length === 1 ? "" : "s"} running` : "Ready to download"} loading={loading} />
      </div>

      <div className="two-col section">
        <div className="stack">
          {active.length > 0 && (
            <section>
              <div className="section-head">
                <h2 className="section-title">
                  In progress <span className="count">{active.length}</span>
                </h2>
              </div>
              <div className="card list-card">
                {active.map(p => (
                  <button key={p.id} className="job" style={{ width: "100%", textAlign: "left" }} onClick={() => actions.open(p.id)}>
                    <div className="job-head">
                      <SiteAvatar url={p.url} />
                      <div className="grow">
                        <div className="project-name truncate">{p.name}</div>
                        <div className="job-activity truncate">{p.activity}</div>
                      </div>
                      <StatusBadge status={p.status} />
                    </div>
                    <ProgressLine p={p} />
                  </button>
                ))}
              </div>
            </section>
          )}
          <section>
            <div className="section-head">
              <h2 className="section-title">
                Recent projects <span className="count">{projects.length}</span>
              </h2>
              {projects.length > 5 && (
                <Button variant="link" onClick={() => go("projects")}>
                  View all <ArrowRight aria-hidden />
                </Button>
              )}
            </div>
            {loading ? (
              <ListSkeleton />
            ) : projects.length ? (
              <div className="card list-card">
                {projects.slice(0, 6).map(p => (
                  <ProjectRow key={p.id} p={p} actions={actions} />
                ))}
              </div>
            ) : (
              <div className="card">
                <Empty
                  icon={<Plus />}
                  title="Your first capture starts here"
                  action={
                    <Button variant="primary" onClick={() => onNew()}>
                      <Plus aria-hidden /> New capture
                    </Button>
                  }
                >
                  Capture a website you own or manage. You will be able to preview it, compare it with the original and download the files.
                </Empty>
              </div>
            )}
          </section>
        </div>

        <aside className="stack">
          <button className="card interactive side-card" onClick={() => go("setup")}>
            <span className="side-icon">
              <Stethoscope aria-hidden />
            </span>
            <span className="grow">
              <span className="row">
                <span className={`status-dot ${s.tone}`} aria-hidden />
                <h3>{s.title}</h3>
              </span>
              <p>{s.detail}. Open System status for browser and server checks.</p>
            </span>
            <ChevronRight aria-hidden style={{ color: "var(--text-3)" }} />
          </button>
          <button className="card interactive side-card" onClick={openSample}>
            <span className="side-icon accent">
              <FlaskConical aria-hidden />
            </span>
            <span className="grow">
              <h3>Explore a sample capture</h3>
              <p>A real test capture with its comparisons, issues and downloadable export.</p>
            </span>
            <ArrowUpRight aria-hidden style={{ color: "var(--text-3)" }} />
          </button>
          <div className="card side-card">
            <span className="side-icon">
              <ShieldCheck aria-hidden />
            </span>
            <span className="grow">
              <h3>Capture responsibly</h3>
              <p>Only copy websites you own or have permission for. SiteMirror respects robots.txt and never logs in, submits forms or bypasses paywalls.</p>
            </span>
          </div>
        </aside>
      </div>
    </>
  );
}

/* ================================================================ Projects */
const FILTERS = [
  { id: "all", label: "All" },
  { id: "active", label: "In progress" },
  { id: "review", label: "Needs review" },
  { id: "ready", label: "Ready" },
  { id: "problems", label: "Failed" },
] as const;
type FilterId = (typeof FILTERS)[number]["id"];
const matches = (p: ProjectSummary, f: FilterId) => f === "all" || (f === "active" ? isActive(p.status) : f === "review" ? p.status === "review" : f === "ready" ? isReady(p.status) : ["failed", "cancelled"].includes(p.status));

export function Projects({ projects, loading, onNew, actions }: { projects: ProjectSummary[]; loading: boolean; onNew: () => void; actions: RowActions }) {
  const [filter, setFilter] = React.useState<FilterId>("all");
  const [query, setQuery] = React.useState("");
  const q = query.trim().toLowerCase();
  const list = projects.filter(p => matches(p, filter) && (!q || `${p.name} ${p.url}`.toLowerCase().includes(q)));
  return (
    <>
      <PageHeader
        title="Projects"
        desc="Every capture in this workspace. Open one to review pages, compare layouts and download the export."
        actions={
          <Button variant="primary" onClick={onNew}>
            <Plus aria-hidden /> New capture
          </Button>
        }
      />
      <div className="toolbar">
        <div className="chips" role="group" aria-label="Filter projects">
          {FILTERS.map(f => {
            const n = projects.filter(p => matches(p, f.id)).length;
            return (
              <button key={f.id} className="chip" aria-pressed={filter === f.id} onClick={() => setFilter(f.id)}>
                {f.label}
                <span className="count">{n}</span>
              </button>
            );
          })}
        </div>
        <SearchInput value={query} onChange={setQuery} placeholder="Search by name or domain" />
      </div>
      {loading ? (
        <ListSkeleton rows={4} />
      ) : list.length ? (
        <div className="card list-card">
          {list.map(p => (
            <ProjectRow key={p.id} p={p} actions={actions} />
          ))}
        </div>
      ) : (
        <div className="card">
          {projects.length ? (
            <Empty icon={<FolderOpen />} title="No projects match" action={<Button variant="secondary" onClick={() => { setFilter("all"); setQuery(""); }}>Clear filters</Button>}>
              Try a different search or filter.
            </Empty>
          ) : (
            <Empty icon={<Plus />} title="No projects yet" action={<Button variant="primary" onClick={onNew}><Plus aria-hidden /> New capture</Button>}>
              Your captures will appear here.
            </Empty>
          )}
        </div>
      )}
    </>
  );
}

/* ================================================================ Activity */
export function ActivityScreen({ projects, loading, actions, health }: { projects: ProjectSummary[]; loading: boolean; actions: RowActions; health: Health | null }) {
  const now = useNow(10000);
  const active = projects.filter(p => isActive(p.status));
  const queuedAhead = (p: ProjectSummary) => active.filter(x => x.status === "queued" && x.createdAt < p.createdAt).length;
  const recent = projects.filter(p => !isActive(p.status)).sort((a, b) => b.updatedAt - a.updatedAt).slice(0, 25);
  return (
    <>
      <PageHeader title="Activity" desc="Live progress of running captures and a history of recent jobs. One capture runs at a time; others wait in the queue." />
      <section>
        <div className="section-head">
          <h2 className="section-title">
            Running and queued <span className="count">{active.length}</span>
          </h2>
          {health && !health.workerOnline && <span className="badge tone-warning"><span className="dot" />Worker offline — jobs are waiting</span>}
        </div>
        {loading ? (
          <ListSkeleton rows={2} />
        ) : active.length ? (
          <div className="card list-card">
            {active.map(p => (
              <button key={p.id} className="job" style={{ width: "100%", textAlign: "left" }} onClick={() => actions.open(p.id)}>
                <div className="job-head">
                  <SiteAvatar url={p.url} />
                  <div className="grow">
                    <div className="project-name truncate">{p.name}</div>
                    <div className="job-activity">{p.status === "queued" ? (queuedAhead(p) ? `Waiting — ${plural(queuedAhead(p), "job")} ahead` : "Starting…") : p.activity}</div>
                  </div>
                  <span className="subtle hide-sm num" style={{ fontSize: 12.5 }}>{duration(now - p.createdAt)}</span>
                  <StatusBadge status={p.status} />
                </div>
                <ProgressLine p={p} />
              </button>
            ))}
          </div>
        ) : (
          <div className="card">
            <Empty icon={<Boxes />} title="Nothing running">New captures appear here with live progress.</Empty>
          </div>
        )}
      </section>
      <section className="section">
        <div className="section-head">
          <h2 className="section-title">Recent jobs</h2>
        </div>
        {recent.length ? (
          <div className="table-wrap card" style={{ padding: 0 }}>
            <table className="table">
              <thead>
                <tr>
                  <th>Project</th>
                  <th className="hide-sm">Pages</th>
                  <th className="hide-sm">Items to review</th>
                  <th className="hide-sm">Duration</th>
                  <th>Status</th>
                </tr>
              </thead>
              <tbody>
                {recent.map(p => (
                  <tr key={p.id} style={{ cursor: "pointer" }} onClick={() => actions.open(p.id)}>
                    <td>
                      <span className="cell-main">{p.name}</span>
                      <span className="cell-sub">{p.activity || host(p.url)}</span>
                    </td>
                    <td className="hide-sm num">{p.pagesCaptured} / {p.pagesSelected || p.pagesTotal}</td>
                    <td className="hide-sm num">{p.issues.error + p.issues.warning || "—"}</td>
                    <td className="hide-sm num">{p.finishedAt ? duration(p.finishedAt - p.createdAt) : "—"}</td>
                    <td>
                      <StatusBadge status={p.status} />
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        ) : (
          <div className="card">
            <Empty icon={<Boxes />} title="No finished jobs yet" />
          </div>
        )}
      </section>
    </>
  );
}

/* ================================================================ Guide */
export function Guide({ onNew }: { onNew: () => void }) {
  const steps = [
    { n: "01", title: "Discover", text: "Enter a public address. SiteMirror reads the sitemap and follows links within your limits, respecting robots.txt. Redirects such as example.com → www.example.com are handled automatically." },
    { n: "02", title: "Review & capture", text: "Pick the pages you want. A real Chromium browser renders each page at every screen size you chose, then saves the final HTML, styles, images, fonts and scripts." },
    { n: "03", title: "Verify", text: "The export is re-opened locally and compared with the original, pixel by pixel, for each screen size and for menus, tabs and accordions. Differences and missing content are listed as items to review." },
    { n: "04", title: "Download & build on it", text: "Download a ZIP with clean, relative links. Serve it locally (npx serve .), edit it in any editor, then deploy it anywhere static files are accepted." },
  ];
  return (
    <>
      <PageHeader
        eyebrow="How it works"
        title="From live website to editable project."
        desc="What SiteMirror captures, how it checks its work, and what to review before you ship."
        actions={
          <Button variant="primary" onClick={onNew}>
            <Plus aria-hidden /> New capture
          </Button>
        }
      />
      <div className="guide-grid">
        {steps.map(s => (
          <div className="card guide-step" key={s.n}>
            <span className="n">{s.n}</span>
            <h3>{s.title}</h3>
            <p>{s.text}</p>
          </div>
        ))}
      </div>
      <div className="section two-col">
        <div className="card card-body">
          <h3 className="card-title" style={{ marginBottom: 10 }}>What you get</h3>
          <ul className="stack-sm" style={{ listStyle: "none", fontSize: 13.5, color: "var(--text-2)" }}>
            {["Rendered HTML for every captured page with working internal links", "Local copies of CSS, images (including srcset & lazy images), fonts and icons", "Small local scripts for menus, tabs, accordions and simple sliders", "A capture report and manifest listing every warning and every source URL", "Side-by-side, overlay and pixel-difference comparisons per screen size"].map(t => (
              <li key={t} className="row" style={{ alignItems: "flex-start" }}>
                <Check aria-hidden style={{ width: 16, color: "var(--brand)", marginTop: 3 }} />
                {t}
              </li>
            ))}
          </ul>
        </div>
        <div className="card card-body">
          <h3 className="card-title" style={{ marginBottom: 10 }}>Clear boundaries</h3>
          <p style={{ fontSize: 13.5, color: "var(--text-2)" }}>
            SiteMirror copies the public frontend only — never PHP, WordPress themes, databases or private files. It does not log in, submit forms, solve CAPTCHAs or bypass paywalls. Forms, search, checkout and other server features need to be reconnected after export. Only capture websites you own or have permission to copy.
          </p>
        </div>
      </div>
    </>
  );
}

export { ListSkeleton };
