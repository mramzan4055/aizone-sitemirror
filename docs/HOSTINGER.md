# Deploying SiteMirror on Hostinger

SiteMirror 3 is a normal Next.js + Node.js app. The dashboard, the capture API, the
background worker and the Chromium browser all run **inside one Node.js process**, so a
single Hostinger Node.js app is enough — no second server, no Docker, no root access.

> **Which Hostinger plan?**
> - **Business / Cloud web hosting (Node.js Web Apps):** works for normal sites. The bundled
>   Chromium starts without root. Big sites use a lot of memory; if captures get killed,
>   lower *Maximum pages* or move to a VPS.
> - **VPS (KVM 2 or higher recommended):** best for heavy or frequent captures. See
>   [DEPLOYMENT.md](DEPLOYMENT.md#vps-hostinger-kvm-or-any-ubuntu-server).

---

## 1. Prepare the upload

Upload the project **without** `node_modules`, `.next` or any `data` folder.
If you downloaded the delivery ZIP, it is already clean — upload it as is.

From a terminal you can create a clean ZIP with:

```bash
zip -r sitemirror.zip . -x "node_modules/*" ".next/*" "capture-service/node_modules/*" "capture-service/test-output/*" ".git/*"
```

## 2. Create the Node.js app in hPanel

1. In hPanel, add a new **Node.js Web App** (upload the ZIP, or connect the GitHub repository).
2. Hostinger detects **Next.js**. Use these settings:

| Setting | Value |
| --- | --- |
| Node.js version | **24.x** (22.x also works) |
| Package manager | npm (auto-detected from `package-lock.json`) |
| Build command | `npm run build` |
| Output directory | `.next` (default) |

Hostinger automatically builds Next.js with `output: "standalone"`. SiteMirror is prepared for
that: the bundled Chromium in `node_modules/@sparticuz/chromium` is explicitly included in the
standalone output.

## 3. Add environment variables

Add these in the app's **Environment variables** section (before the first deploy, or edit them
later and redeploy):

| Name | Value | Notes |
| --- | --- | --- |
| `ADMIN_PASSWORD` | a long password | **Required.** Without it the dashboard stays locked. |
| `DATA_DIR` | e.g. `/home/u123456789/sitemirror-data` | Recommended. Must be **outside** the app folder so redeploys never delete captures. If you skip it, `~/sitemirror-data` is used. |
| `SESSION_SECRET` | 32+ random characters | Optional. Keeps users signed in when the password changes. |

Nothing else is needed. Do **not** set `CAPTURE_API_URL` — that is only for a separate capture server.

## 4. Deploy and check

1. Deploy (or **Redeploy** after changing variables).
2. Open the app URL → sign in with `ADMIN_PASSWORD`.
3. Go to **System status** → press **Test browser**.
   - The first run unpacks Chromium (~60 MB) into `DATA_DIR/.chromium`; it can take 10–30 seconds.
   - Expected result: *Bundled Chromium … started without the OS sandbox (normal on shared hosting)*.
4. Start a capture from **Overview**. Progress updates live; the worker runs inside the app.

## 5. Everyday operations

- **Updates:** upload the new version and redeploy. Projects survive because they live in `DATA_DIR`.
- **Backups:** download the whole `DATA_DIR` folder (it contains `sitemirror.sqlite` and one folder per project).
- **Disk space:** each project keeps screenshots and a ZIP. Delete old projects from the project menu → *Delete*.
- **Restart:** use the app's restart button in hPanel. Running captures resume from their last checkpoint after ~45 seconds.

## Troubleshooting

| Symptom | Fix |
| --- | --- |
| Login page says *One step before you start* | `ADMIN_PASSWORD` is missing or shorter than 8 characters. Add it and redeploy. |
| *Test browser* fails with `error while loading shared libraries` | SiteMirror retries automatically with its bundled libraries. If it still fails, the plan blocks headless browsers — use a VPS, or run the capture engine on a VPS and set `CAPTURE_API_URL`/`CAPTURE_API_KEY` here. |
| Captures stop at random points on big sites | The host killed Chromium for memory. Lower *Maximum pages*, choose fewer screen sizes, or use a VPS. |
| *Node.js 22.17 or newer* error | Select Node 24 (or 22.17+) in the app settings and redeploy. |
| Build fails | Make sure `package-lock.json` was uploaded and no `pnpm-lock.yaml` exists. Build locally with `npm ci && npm run build` to see the full error. |
| Non-Latin text renders as boxes in screenshots | Put `.ttf` fonts (e.g. Noto Nastaliq Urdu, Noto Sans Arabic) in `DATA_DIR/fonts` and restart. |

Hostinger references: [Creating a Node.js app](https://docs.hostinger.com/node.js/creating-an-app) ·
[Next.js on Hostinger](https://docs.hostinger.com/node.js/overview-1/next) ·
[Environment variables](https://docs.hostinger.com/node.js/environment-variables) ·
[Redeploying](https://www.hostinger.com/support/how-to-redeploy-a-node-js-application/)
