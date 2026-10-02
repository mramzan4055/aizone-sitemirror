# Later WordPress connector

1. Add a plugin that verifies administrator permissions and creates jobs through the existing API using server-held scoped credentials.
2. Provide opt-in authenticated asset/theme information only from the owner's installed plugin; do not confuse that additional access with public-URL capture.
3. Send page selections, export status and warnings back to WordPress. Keep Chromium in the external worker.
4. Add token rotation, per-site permissions and per-job quotas before supporting customers.
5. Evaluate a separate migration/import flow for media, menus and templates. Elementor/widget reconstruction is a distinct feature and must not be presented as automatic from a snapshot.

No plugin or browser extension is included in this phase.
