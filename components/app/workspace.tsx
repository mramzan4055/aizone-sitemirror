"use client";

import * as React from "react";
import { Toaster, toast } from "sonner";
import { TriangleAlert } from "lucide-react";
import { Button } from "@/components/ui/button";
import { TipProvider } from "@/components/ui/controls";
import { Confirm, Dialog, DialogContent } from "@/components/ui/overlays";
import { Alert } from "@/components/ui/misc";
import { MobileNav, Sidebar, Topbar } from "./shell";
import { ActivityScreen, Guide, Overview, Projects, type RowActions } from "./screens";
import { ProjectDetail, ProjectSkeleton, type DetailActions } from "./project";
import { NewCaptureDialog } from "./new-capture";
import { Setup } from "./setup";
import { useHealth, useProject, useProjects, useRoute, useTheme, type View } from "@/lib/hooks";
import { api, isActive, withSummary, type Project, type ProjectSummary } from "@/lib/sitemirror";
import { brand } from "@/lib/brand";

type Target = Pick<ProjectSummary, "id" | "name" | "url" | "status">;

const VIEW_TITLE: Record<View, string> = { overview: "Overview", projects: "Projects", activity: "Activity", setup: "System status", guide: "Capture guide", project: "Project", sample: "Sample capture" };

export function Workspace() {
  const [route, navigate] = useRoute();
  const { projects, loading, error, refresh } = useProjects();
  const { health, refresh: refreshHealth } = useHealth(projects.some(p => isActive(p.status)));
  const { effective } = useTheme();
  const detail = useProject(route.view === "project" ? route.id : undefined);
  const [sample, setSample] = React.useState<Project | null>(null);
  const [sampleError, setSampleError] = React.useState("");
  const [newOpen, setNewOpen] = React.useState(false);
  const [newUrl, setNewUrl] = React.useState("");
  const [navOpen, setNavOpen] = React.useState(false);
  const [busy, setBusy] = React.useState<string | null>(null);
  const [confirmDelete, setConfirmDelete] = React.useState<Target | null>(null);
  const [renameTarget, setRenameTarget] = React.useState<Target | null>(null);
  const [renameValue, setRenameValue] = React.useState("");

  const go = React.useCallback((view: View) => {
    setNavOpen(false);
    navigate({ view });
  }, [navigate]);
  const open = React.useCallback((id: string) => navigate({ view: "project", id }), [navigate]);
  const openNew = React.useCallback((url = "") => {
    setNewUrl(url);
    setNewOpen(true);
    setNavOpen(false);
  }, []);

  // "N" opens a new capture (when not typing in a field).
  React.useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      if (e.key !== "n" && e.key !== "N") return;
      if (e.metaKey || e.ctrlKey || e.altKey || e.defaultPrevented) return;
      const t = e.target as HTMLElement;
      if (t.closest("input, textarea, select, [contenteditable], [role=dialog], [role=menu], [role=listbox]")) return;
      e.preventDefault();
      openNew();
    };
    window.addEventListener("keydown", onKey);
    return () => window.removeEventListener("keydown", onKey);
  }, [openNew]);

  // Sample capture (static files in /public/sample).
  React.useEffect(() => {
    if (route.view !== "sample" || sample) return;
    fetch("/sample/project.json")
      .then(r => (r.ok ? r.json() : Promise.reject(new Error("The sample capture is not available."))))
      .then((p: Project) => setSample({ ...withSummary(p), sample: true }))
      .catch(e => setSampleError((e as Error).message));
  }, [route.view, sample]);

  const refreshAll = React.useCallback(async () => {
    await Promise.all([refresh(), route.view === "project" ? detail.refresh() : Promise.resolve()]);
  }, [refresh, detail, route.view]);

  async function run(kind: string, fn: () => Promise<unknown>, success?: string) {
    setBusy(kind);
    try {
      await fn();
      if (success) toast.success(success);
      await refreshAll();
    } catch (e) {
      toast.error((e as Error).message);
    } finally {
      setBusy(null);
    }
  }

  const cancel = (p: Target) => run("cancel", () => api(`projects/${p.id}/cancel`, {}), "Capture cancelled");
  const retry = (p: Target) => run("retry", () => api(`projects/${p.id}/retry`, {}), "Retry queued — completed pages are kept");
  const again = (p: Target) =>
    run("again", async () => {
      const full = p.id === detail.project?.id ? detail.project : await api<Project>(`projects/${p.id}`);
      const s = full.settings;
      const created = await api<Project>("projects", { url: full.url, name: full.name, permission: true, quick: full.quick ?? false, parentProjectId: full.id, settings: { ...s, maxMB: Math.round(s.maxBytes / 1048576) }, figma: full.figma ? { fidelityProfile: full.figma.fidelityProfile, components: full.figma.components, tokens: full.figma.tokens, interactions: full.figma.interactions, motion: full.figma.motion } : undefined });
      toast.success("New revision queued", { description: "Same address/settings with Smart Re-import lineage preserved." });
      open(created.id);
    });
  const capture = (p: Project, pages: string[]) => run("capture", () => api(`projects/${p.id}/capture`, { pages }), `Capturing ${pages.length} page${pages.length === 1 ? "" : "s"}`);
  const doDelete = async () => {
    if (!confirmDelete) return;
    const target = confirmDelete;
    setBusy("delete");
    try {
      await api(`projects/${target.id}/delete`, {});
      toast.success(`Deleted ${target.name}`);
      setConfirmDelete(null);
      if (route.view === "project" && route.id === target.id) navigate({ view: "projects" }, { replace: true });
      await refresh();
    } catch (e) {
      toast.error((e as Error).message);
    } finally {
      setBusy(null);
    }
  };
  const doRename = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!renameTarget || !renameValue.trim()) return;
    const target = renameTarget;
    setRenameTarget(null);
    await run("rename", () => api(`projects/${target.id}/rename`, { name: renameValue.trim() }), "Project renamed");
  };
  const signOut = async () => {
    await fetch("/api/auth/logout", { method: "POST" }).catch(() => {});
    window.location.replace("/login"); // full reload clears all client state
  };

  const rowActions: RowActions = { open, cancel, retry, again, remove: p => setConfirmDelete(p) };
  const detailActions: DetailActions = {
    back: () => (route.view === "sample" ? go("overview") : go("projects")),
    cancel,
    retry,
    again,
    capture,
    remove: p => setConfirmDelete(p),
    rename: p => {
      setRenameValue(p.name);
      setRenameTarget(p);
    },
  };

  const activeCount = projects.filter(p => isActive(p.status)).length;
  const crumbs: { label: string; onClick?: () => void }[] = [{ label: brand.company, onClick: () => go("overview") }];
  if (route.view === "project") crumbs.push({ label: "Projects", onClick: () => go("projects") }, { label: detail.project?.name || "…" });
  else if (route.view === "sample") crumbs.push({ label: "Sample capture" });
  else crumbs.push({ label: VIEW_TITLE[route.view] });

  const sidebarProps = { route, go, onNew: () => openNew(), activeCount, projectCount: projects.length, health };

  let screen: React.ReactNode;
  switch (route.view) {
    case "project":
      screen = detail.project && detail.project.id === route.id ? (
        <ProjectDetail project={detail.project} tab={route.tab} setTab={t => navigate({ view: "project", id: route.id, tab: t }, { replace: true })} actions={detailActions} busy={busy} />
      ) : (
        <ProjectSkeleton onBack={() => go("projects")} error={detail.error} />
      );
      break;
    case "sample":
      screen = sample ? <ProjectDetail project={sample} tab={route.tab} setTab={t => navigate({ view: "sample", tab: t }, { replace: true })} actions={detailActions} busy={null} /> : <ProjectSkeleton onBack={() => go("overview")} error={sampleError} />;
      break;
    case "projects":
      screen = <Projects projects={projects} loading={loading} onNew={() => openNew()} actions={rowActions} />;
      break;
    case "activity":
      screen = <ActivityScreen projects={projects} loading={loading} actions={rowActions} health={health} />;
      break;
    case "setup":
      screen = <Setup health={health} refreshHealth={refreshHealth} />;
      break;
    case "guide":
      screen = <Guide onNew={() => openNew()} />;
      break;
    default:
      screen = <Overview projects={projects} loading={loading} health={health} onNew={openNew} go={go} actions={rowActions} openSample={() => navigate({ view: "sample" })} />;
  }

  return (
    <TipProvider>
      <div className="app">
        <Sidebar {...sidebarProps} />
        <MobileNav open={navOpen} onOpenChange={setNavOpen}>
          <Sidebar {...sidebarProps} />
        </MobileNav>
        <div className="main">
          <Topbar crumbs={crumbs} onMenu={() => setNavOpen(true)} onSignOut={signOut} />
          <main className="content" id="main">
            {error && !loading && (
              <div style={{ marginBottom: 18 }}>
                <Alert tone="danger" icon={<TriangleAlert aria-hidden />} action={<Button size="sm" variant="secondary" onClick={() => refresh()}>Retry</Button>}>
                  {error}
                </Alert>
              </div>
            )}
            {screen}
            <footer className="footer">
              <span>
                {brand.company} {brand.product} · {brand.tagline}
              </span>
              <span>Capture only websites you own or have permission to copy.</span>
            </footer>
          </main>
        </div>
      </div>

      <NewCaptureDialog
        open={newOpen}
        onOpenChange={setNewOpen}
        initialUrl={newUrl}
        health={health}
        onCreated={p => {
          setNewOpen(false);
          refresh();
          open(p.id);
        }}
      />

      <Confirm
        open={!!confirmDelete}
        onOpenChange={v => !v && setConfirmDelete(null)}
        title={`Delete “${confirmDelete?.name}”?`}
        description={confirmDelete && isActive(confirmDelete.status) ? "The running capture will be stopped. All pages, screenshots and downloads for this project are removed permanently." : "All pages, screenshots and downloads for this project are removed permanently. This cannot be undone."}
        confirmLabel="Delete project"
        busy={busy === "delete"}
        onConfirm={doDelete}
      />

      <Dialog open={!!renameTarget} onOpenChange={v => !v && setRenameTarget(null)}>
        <DialogContent
          size="sm"
          title="Rename project"
          footer={
            <>
              <Button variant="secondary" onClick={() => setRenameTarget(null)}>Cancel</Button>
              <Button variant="primary" type="submit" form="rename-form" disabled={!renameValue.trim()}>Save</Button>
            </>
          }
        >
          <form id="rename-form" className="dialog-body" onSubmit={doRename}>
            <input className="input" autoFocus maxLength={100} value={renameValue} onChange={e => setRenameValue(e.target.value)} aria-label="Project name" />
          </form>
        </DialogContent>
      </Dialog>

      <Toaster theme={effective} position="bottom-right" closeButton richColors={false} />
    </TipProvider>
  );
}
