# Known limitations

- The hosted dashboard requires deployment of the supplied Node capture service. No durable Chromium host was provisioned in this environment. Its disconnected state is intentional and explicit.
- This release produces frontend snapshots, not original backend/theme source. Forms, login, search, checkout, booking and remote APIs need reconstruction.
- High fidelity was demonstrated on the controlled fixture. No universal fidelity claim follows from it. A third-party public-site capture was not run in the restricted environment.
- Safe snapshots preserve DOM and CSS, with replacements for semantic ARIA toggles/tabs, native details and a documented slider contract. Framework hydration, custom sliders, canvas/WebGL, proprietary modals and JS-only responsive markup are not generally reconstructed.
- Default HTML is taken from the first selected viewport. Assets and screenshots cover all selected viewports; sites that use completely different mobile DOM may require manual responsive reconstruction.
- Script-preservation mode retains external script tags, removes inline bootstraps/event handlers, and blocks outbound API access. It can break apps and needs review. Static/dynamic ES module import graphs are not fully rewritten.
- Captured service workers and frames are excluded. Streaming/protected media and oversized downloads cannot be mirrored.
- Comparisons cover the viewport at the top of each page and at most three safe semantic interaction candidates per page/viewport. They are not full-page or exhaustive functional tests. Dynamic areas are not masked. Slider behavior is tested on the fixture, but generic slider state exploration is not implemented.
- Discovery is bounded to 100 pages, five levels and four sitemaps. Query variants stay distinct; canonical tags do not merge pages. Identical content at different URLs is not deduplicated by content fingerprint in this release.
- The request boundary blocks private/reserved DNS results and pins Node connections. Production still requires a dedicated sandboxed host with outbound network controls. Default browser policy enables the Chromium sandbox; the local fixture harness disabled it only for the isolated root-run test environment.
- Pause/resume, public multi-user permissions, scheduled captures, deletion/retention UI, object storage and WordPress integration are not implemented. Cancel plus checkpoint retry is available.
- Reports and ZIPs are retained on disk. The Docker deployment and live remote integration were not executed here. Follow DEPLOYMENT.md and verify your actual host before inviting users.
