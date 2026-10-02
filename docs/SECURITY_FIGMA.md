# Figma Engine security model

Production/default import is offline. The packaged plugin manifest allows no network domains. No converter API, API key, hosted renderer, CDN dependency or remote relay is required.

## Trust boundaries

- Website HTML/CSS/SVG/media are untrusted input even when the user owns the site.
- SiteMirror browser capture keeps the existing SSRF/DNS/request policy. Critical IP/CIDR classification is now first-party on Node built-ins rather than depending on an optional runtime package.
- SMFIG is treated as untrusted input by the Figma plugin and validated again.
- Figma document content may contain valuable designer edits; Smart Re-import must not blindly overwrite it.

## Controls

- protocol/version, duplicate IDs, depth/node/screen and asset budgets validated;
- deterministic asset table offsets and SHA-256 verified by first-party SMFIG unpacker/compiler tests; the plugin UI independently hashes every bundled asset before streaming and the sandbox re-validates content-addressed IDs, hash format, MIME and byte budgets;
- server-side SVG uses a parsed sanitizer (`cheerio` XML mode) removing executable/foreign content, event handlers and unsafe external URLs;
- importer refuses/falls back on SVG containing scripts, `foreignObject`, event handlers, embed/object/iframe/audio/video content, unsafe external hrefs or executable URL forms before Figma parsing; the parsed server sanitizer remains the primary sanitizer;
- secret-like query parameters are redacted in design-asset metadata;
- ImagePaint scale mode never emits `STRETCH`;
- binary asset transfer is local, bounded and acknowledgement-paced;
- plugin `documentAccess` uses dynamic-page and calls `loadAllPagesAsync` only for Smart Re-import discovery;
- no production Live Link is enabled. A future loopback Live Link must use the separate source-of-truth security profile/pairing protocol.

## Known security release gate

Run hostile SVG, malformed bundle, duplicated/overlapping chunk, oversized asset/header, deeply nested node and malicious interaction fixtures inside current Figma Desktop/Web before production certification.
