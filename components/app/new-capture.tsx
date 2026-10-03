"use client";

import * as React from "react";
import { ArrowRight, ChevronDown, Globe, Monitor, ShieldCheck, Smartphone, Tablet, TriangleAlert } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Checkbox, Segmented, Select, Switch } from "@/components/ui/controls";
import { Dialog, DialogContent } from "@/components/ui/overlays";
import { Alert, Field } from "@/components/ui/misc";
import { api, type Health, type Project, type Viewport } from "@/lib/sitemirror";

const VIEWPORTS: { id: Viewport; label: string; icon: React.ReactNode; size: string }[] = [
  { id: "desktop", label: "Desktop", icon: <Monitor aria-hidden />, size: "1440 × 900" },
  { id: "tablet", label: "Tablet", icon: <Tablet aria-hidden />, size: "768 × 1024" },
  { id: "mobile", label: "Mobile", icon: <Smartphone aria-hidden />, size: "390 × 844" },
];
const DEFAULT_DIMENSIONS = { desktop: { width: 1440, height: 900 }, tablet: { width: 768, height: 1024 }, mobile: { width: 390, height: 844 } };

type Form = {
  url: string;
  name: string;
  mode: "multi" | "single";
  review: boolean;
  views: Viewport[];
  quality: "fast" | "balanced" | "detailed" | "custom";
  maxPages: number;
  depth: number;
  include: string;
  exclude: string;
  subdomains: boolean;
  speed: string;
  scripts: "safe" | "adaptive" | "preserve";
  seoMode: "neutralize" | "source";
  settleMs: number;
  maxMB: number;
  maxMinutes: number;
  figmaFidelity: "EDITABLE_FIRST" | "BALANCED" | "PIXEL_FIRST";
  figmaComponents: "OFF" | "SUGGESTED" | "AGGRESSIVE";
  figmaTokens: "OFF" | "CSS_ONLY" | "CSS_AND_INFERRED";
  figmaInteractions: "OFF" | "LINKS" | "SAFE";
  figmaMotion: "OFF" | "SAFE";
  dimensions: typeof DEFAULT_DIMENSIONS;
  permission: boolean;
};
const initial = (url = ""): Form => ({ url, name: "", mode: "multi", review: true, views: ["desktop", "mobile"], quality: "balanced", maxPages: 50, depth: 2, include: "", exclude: "", subdomains: false, speed: "750", scripts: "adaptive", seoMode: "neutralize", settleMs: 900, maxMB: 150, maxMinutes: 20, figmaFidelity: "BALANCED", figmaComponents: "SUGGESTED", figmaTokens: "CSS_AND_INFERRED", figmaInteractions: "SAFE", figmaMotion: "SAFE", dimensions: DEFAULT_DIMENSIONS, permission: false });

export function NewCaptureDialog({ open, onOpenChange, initialUrl, health, onCreated }: { open: boolean; onOpenChange: (v: boolean) => void; initialUrl: string; health: Health | null; onCreated: (p: Project) => void }) {
  const [form, setForm] = React.useState<Form>(() => initial(initialUrl));
  const [busy, setBusy] = React.useState(false);
  const [error, setError] = React.useState("");
  const set = <K extends keyof Form>(key: K, value: Form[K]) => setForm(f => ({ ...f, [key]: value }));
  const setQuality = (quality: Form["quality"]) => setForm(f => {
    if (quality === "fast") return { ...f, quality, views: ["desktop"], speed: "250", scripts: "safe", settleMs: 400 };
    if (quality === "detailed") return { ...f, quality, views: ["desktop", "tablet", "mobile"], speed: "750", scripts: "adaptive", settleMs: 1500, maxMB: Math.max(f.maxMB, 200), maxMinutes: Math.max(f.maxMinutes, 25) };
    if (quality === "balanced") return { ...f, quality, views: ["desktop", "mobile"], speed: "750", scripts: "adaptive", settleMs: 900 };
    return { ...f, quality };
  });

  // Fresh form (with the URL typed on the overview) every time the dialog opens.
  const [lastOpen, setLastOpen] = React.useState(open);
  if (open !== lastOpen) {
    setLastOpen(open);
    if (open) {
      setForm(f => ({ ...initial(initialUrl), permission: f.permission }));
      setError("");
    }
  }

  async function submit(e: React.FormEvent) {
    e.preventDefault();
    if (!form.views.length) return setError("Choose at least one screen size.");
    if (!form.permission) return setError("Please confirm you have permission to copy this website.");
    setBusy(true);
    setError("");
    try {
      const project = await api<Project>("projects", {
        url: form.url,
        name: form.name,
        permission: form.permission,
        quick: form.mode === "single" || !form.review,
        settings: { mode: form.mode, maxPages: form.maxPages, depth: form.depth, include: form.include, exclude: form.exclude, subdomains: form.subdomains, viewports: form.views, dimensions: form.dimensions, delayMs: Number(form.speed), scripts: form.scripts, seoMode: form.seoMode, settleMs: form.settleMs, maxMB: form.maxMB, maxMinutes: form.maxMinutes },
        figma: { fidelityProfile: form.figmaFidelity, components: form.figmaComponents, tokens: form.figmaTokens, interactions: form.figmaInteractions, motion: form.figmaMotion },
      });
      toast.success("Capture queued", { description: `${project.name} will start ${health?.workerOnline ? "in a moment" : "when the worker is online"}.` });
      onCreated(project);
    } catch (err) {
      setError((err as Error).message);
    } finally {
      setBusy(false);
    }
  }

  const reviewFirst = form.mode === "multi" && form.review;
  const workerDown = health && (!health.connected || !health.workerOnline);

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent
        title="New capture"
        description="Turn a public website into an editable, verified frontend project."
        footer={
          <>
            <span className="subtle hide-sm" style={{ fontSize: 12.5, marginRight: "auto" }}>
              {reviewFirst ? "You will choose pages before capture." : "Pages are captured automatically."}
            </span>
            <Button variant="secondary" onClick={() => onOpenChange(false)}>
              Cancel
            </Button>
            <Button variant="primary" type="submit" form="new-capture" loading={busy}>
              {reviewFirst ? "Discover pages" : "Start capture"}
              {!busy && <ArrowRight aria-hidden />}
            </Button>
          </>
        }
      >
        <form id="new-capture" className="dialog-body" onSubmit={submit} noValidate={false}>
          <Field label="Website address" htmlFor="nc-url" hint="A domain like example.com or a full link to the first page." error="Enter the website address.">
            <div className="input-group">
              <Globe aria-hidden />
              <input id="nc-url" className="input" required autoFocus inputMode="url" autoComplete="url" spellCheck={false} placeholder="example.com" value={form.url} onChange={e => set("url", e.target.value)} />
            </div>
          </Field>
          <Field label="Project name" optional htmlFor="nc-name">
            <input id="nc-name" className="input" maxLength={100} placeholder="Defaults to the domain" value={form.name} onChange={e => set("name", e.target.value)} />
          </Field>

          <div className="field">
            <span className="field-label">Scope</span>
            <Segmented
              label="Capture scope"
              value={form.mode}
              onChange={v => set("mode", v)}
              options={[
                { value: "multi", label: "Multiple pages" },
                { value: "single", label: "Single page" },
              ]}
            />
          </div>

          <div className="field">
            <span className="field-label">Capture quality</span>
            <Segmented
              label="Capture quality"
              value={form.quality}
              onChange={v => setQuality(v as Form["quality"])}
              options={[
                { value: "fast", label: "Fast" },
                { value: "balanced", label: "Balanced" },
                { value: "detailed", label: "Detailed" },
              ]}
            />
            <span className="field-hint">
              {form.quality === "fast" ? "Desktop only, faster crawl." : form.quality === "detailed" ? "Desktop, tablet and mobile with longer dynamic-content settling and deeper verification." : form.quality === "custom" ? "Custom screen selection from Advanced settings." : "Recommended: desktop + mobile with balanced crawl speed."}
            </span>
          </div>

          {form.mode === "multi" && (
            <label className="row" style={{ justifyContent: "space-between", gap: 16 }}>
              <span>
                <span className="field-label">Review pages before capturing</span>
                <span className="field-hint">Recommended. Turn off to capture every discovered page automatically.</span>
              </span>
              <Switch checked={form.review} onCheckedChange={v => set("review", v)} aria-label="Review pages before capturing" />
            </label>
          )}

          <details className="issue-group">
            <summary>
              Advanced settings
              <ChevronDown className="chev" aria-hidden />
            </summary>
            <div style={{ padding: "4px 14px 16px", display: "grid", gap: 14 }}>
              <div className="field">
                <span className="field-label">Screen sizes</span>
                <div className="field-grid" style={{ gridTemplateColumns: "repeat(3, minmax(0,1fr))" }}>
                  {VIEWPORTS.map(v => {
                    const on = form.views.includes(v.id);
                    return (
                      <label key={v.id} className="card" style={{ display: "grid", gap: 6, padding: "12px 12px 10px", cursor: "pointer", borderColor: on ? "var(--brand)" : undefined, boxShadow: on ? "var(--ring)" : undefined }}>
                        <span className="row" style={{ justifyContent: "space-between" }}>
                          <span className="row" style={{ gap: 7, fontWeight: 550, fontSize: 13.5 }}>{v.icon}{v.label}</span>
                          <Checkbox checked={on} onCheckedChange={c => setForm(f => ({ ...f, quality: "custom", views: c ? [...f.views, v.id] : f.views.filter(x => x !== v.id) }))} aria-label={v.label} />
                        </span>
                        <span className="subtle mono" style={{ fontSize: 11.5 }}>{form.dimensions[v.id].width} × {form.dimensions[v.id].height}</span>
                      </label>
                    );
                  })}
                </div>
              </div>
              <div className="field-grid">
                <Field label="Maximum pages" htmlFor="nc-max">
                  <input id="nc-max" className="input" type="number" min={1} max={200} disabled={form.mode === "single"} value={form.mode === "single" ? 1 : form.maxPages} onChange={e => set("maxPages", Number(e.target.value))} />
                </Field>
                <Field label="Link depth" htmlFor="nc-depth">
                  <input id="nc-depth" className="input" type="number" min={0} max={5} disabled={form.mode === "single"} value={form.depth} onChange={e => set("depth", Number(e.target.value))} />
                </Field>
              </div>
              <Field label="Only include paths" optional htmlFor="nc-inc" hint="Comma separated, * as wildcard. Example: /services*, /about">
                <input id="nc-inc" className="input mono" value={form.include} onChange={e => set("include", e.target.value)} placeholder="/services*, /about" />
              </Field>
              <Field label="Exclude paths" optional htmlFor="nc-exc">
                <input id="nc-exc" className="input mono" value={form.exclude} onChange={e => set("exclude", e.target.value)} placeholder="/blog/page/*, /tag/*" />
              </Field>
              <label className="row" style={{ justifyContent: "space-between" }}>
                <span className="field-label">Include subdomains</span>
                <Switch checked={form.subdomains} onCheckedChange={v => set("subdomains", v)} aria-label="Include subdomains" />
              </label>
              <div className="field-grid">
                <div className="field">
                  <span className="field-label">Crawl speed</span>
                  <Select label="Crawl speed" value={form.speed} onChange={v => setForm(f => ({ ...f, quality: "custom", speed: v }))} options={[{ value: "1500", label: "Gentle · 1.5 s between pages" }, { value: "750", label: "Balanced · 0.75 s" }, { value: "250", label: "Fast · 0.25 s" }]} />
                </div>
                <div className="field">
                  <span className="field-label">Scripts</span>
                  <Select label="Script handling" value={form.scripts} onChange={v => set("scripts", v as Form["scripts"])} options={[{ value: "adaptive", label: "Adaptive fidelity · recommended" }, { value: "safe", label: "Safe static snapshot" }, { value: "preserve", label: "Preserve scripts · experimental" }]} />
                </div>
              </div>
              <div className="field-grid">
                <div className="field">
                  <span className="field-label">SEO metadata</span>
                  <Select label="SEO metadata" value={form.seoMode} onChange={v => set("seoMode", v as Form["seoMode"])} options={[{ value: "neutralize", label: "Neutralize source-domain SEO · recommended" }, { value: "source", label: "Keep original canonical / JSON-LD" }]} />
                </div>
                <Field label="Dynamic settle (ms)" htmlFor="nc-settle" hint="Extra time after scrolling for Framer Motion, GSAP, AOS and delayed hero content.">
                  <input id="nc-settle" className="input" type="number" min={250} max={4000} step={50} value={form.settleMs} onChange={e => set("settleMs", Number(e.target.value))} />
                </Field>
              </div>
              <div className="field">
                <span className="field-label">Figma export engine</span>
                <span className="field-hint">Generated automatically with the frontend ZIP. Balanced keeps fidelity first while still creating editable design-system primitives.</span>
              </div>
              <div className="field-grid">
                <div className="field">
                  <span className="field-label">Figma fidelity</span>
                  <Select label="Figma fidelity" value={form.figmaFidelity} onChange={v => set("figmaFidelity", v as Form["figmaFidelity"])} options={[{ value: "BALANCED", label: "Balanced · recommended" }, { value: "EDITABLE_FIRST", label: "Editable first" }, { value: "PIXEL_FIRST", label: "Pixel first" }]} />
                </div>
                <div className="field">
                  <span className="field-label">Components</span>
                  <Select label="Figma components" value={form.figmaComponents} onChange={v => set("figmaComponents", v as Form["figmaComponents"])} options={[{ value: "SUGGESTED", label: "Suggested · recommended" }, { value: "AGGRESSIVE", label: "Aggressive" }, { value: "OFF", label: "Off" }]} />
                </div>
              </div>
              <div className="field-grid">
                <div className="field">
                  <span className="field-label">Variables / tokens</span>
                  <Select label="Figma variables" value={form.figmaTokens} onChange={v => set("figmaTokens", v as Form["figmaTokens"])} options={[{ value: "CSS_AND_INFERRED", label: "CSS + inferred" }, { value: "CSS_ONLY", label: "CSS variables only" }, { value: "OFF", label: "Off" }]} />
                </div>
                <div className="field">
                  <span className="field-label">Prototype + motion</span>
                  <Select label="Prototype interactions" value={`${form.figmaInteractions}/${form.figmaMotion}`} onChange={v => { const [interactions, motion] = String(v).split("/"); setForm(f => ({ ...f, figmaInteractions: interactions as Form["figmaInteractions"], figmaMotion: motion as Form["figmaMotion"] })); }} options={[{ value: "SAFE/SAFE", label: "Safe links + motion metadata" }, { value: "LINKS/OFF", label: "Links only" }, { value: "OFF/OFF", label: "Off" }]} />
                </div>
              </div>
              <div className="field-grid">
                <Field label="Asset budget (MB)" htmlFor="nc-mb">
                  <input id="nc-mb" className="input" type="number" min={10} max={750} value={form.maxMB} onChange={e => set("maxMB", Number(e.target.value))} />
                </Field>
                <Field label="Time limit (minutes)" htmlFor="nc-min">
                  <input id="nc-min" className="input" type="number" min={1} max={60} value={form.maxMinutes} onChange={e => set("maxMinutes", Number(e.target.value))} />
                </Field>
              </div>
              {form.views.map(v => (
                <div className="field-grid" key={v}>
                  <Field label={`${v[0].toUpperCase() + v.slice(1)} width`} htmlFor={`nc-${v}-w`}>
                    <input id={`nc-${v}-w`} className="input" type="number" min={320} max={1920} value={form.dimensions[v].width} onChange={e => set("dimensions", { ...form.dimensions, [v]: { ...form.dimensions[v], width: Number(e.target.value) } })} />
                  </Field>
                  <Field label="Height" htmlFor={`nc-${v}-h`}>
                    <input id={`nc-${v}-h`} className="input" type="number" min={480} max={1200} value={form.dimensions[v].height} onChange={e => set("dimensions", { ...form.dimensions, [v]: { ...form.dimensions[v], height: Number(e.target.value) } })} />
                  </Field>
                </div>
              ))}
              <p className="field-hint">Adaptive fidelity waits for late-rendered content, keeps first-party bootstrap scripts when useful, localises videos and other media, and still blocks outbound APIs/forms in the export. Safe mode removes executable source scripts; Preserve mode keeps more source scripts for difficult sites.</p>
            </div>
          </details>

          <label className="alert tone-brand" style={{ cursor: "pointer" }}>
            <Checkbox checked={form.permission} onCheckedChange={v => set("permission", v === true)} aria-label="I have permission" />
            <span>
              <strong>I own this website or have the owner&apos;s permission</strong> to copy its public frontend.
            </span>
            <ShieldCheck aria-hidden style={{ marginLeft: "auto", width: 18, color: "var(--brand-soft-text)" }} />
          </label>

          {workerDown && (
            <Alert tone="warning" icon={<TriangleAlert aria-hidden />}>
              The capture worker is offline. Your capture will wait in the queue and start automatically when it is back.
            </Alert>
          )}
          {error && (
            <Alert tone="danger" icon={<TriangleAlert aria-hidden />}>
              {error}
            </Alert>
          )}
        </form>
      </DialogContent>
    </Dialog>
  );
}
