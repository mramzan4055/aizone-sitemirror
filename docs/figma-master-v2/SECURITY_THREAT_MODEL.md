# Security and Privacy Threat Model

## Trust boundaries

Untrusted inputs include:
- captured webpage DOM/CSS/SVG/assets;
- `.smfig` / `.smfig.json` supplied by a user;
- local Live Link messages;
- image/video/font metadata;
- URLs and text from the source site.

The Figma document is user data and must not be exfiltrated.

## Core threats and controls

| Threat | Control |
|---|---|
| malicious SVG/script/event attributes | parsed allow-list sanitizer; no scripts, event handlers, foreignObject execution, external refs |
| network beacon in asset/SVG | embed bytes; strip external refs; offline manifest |
| oversized JSON / deep nesting | hard byte/node/depth/string/asset budgets before traversal/allocation |
| compression bomb | v2 first-party uncompressed bundle initially; explicit lengths + hashes |
| MIME spoofing | sniff magic bytes and compare declared MIME |
| malformed image/video | let Figma decoder fail safely; cap bytes/dimensions; fallback/report |
| prototype URL abuse | only http/https/mailto/tel or known internal route policies; display external URLs in preflight |
| password/private form capture | redact password values and configurable sensitive inputs; never serialize browser storage/cookies/auth headers |
| CSS `url()` secret tokens | hydrate only normal visual resources through SiteMirror's existing allowed capture path; strip credentials/query secrets from provenance where configured |
| live-link hijack | loopback binding + user pairing + authenticated messages + replay protection |
| arbitrary local file read | protocol has no free-form path read command |
| plugin internet access | offline manifest `allowedDomains:["none"]`; Live Link exact loopback only |
| destructive re-import | merge plan + conflict UI + staging/rollback |
| denial through huge canvas | screen/node/layer/asset limits and per-phase cancellation |

## Data minimization

Do not serialize:
- cookies;
- localStorage/sessionStorage values;
- auth headers;
- password fields;
- hidden secrets/API keys discovered in scripts;
- browser history;
- unrelated page network traffic.

Source provenance should prefer file/component identifiers over source-code content.

## SVG policy

Production sanitizer should parse XML and reconstruct an allowed tree. Recommended reject/strip categories:
- `<script>`;
- inline event handlers;
- remote `<image>`, `<use>`, `<a>` or CSS URLs unless already hydrated and rewritten to embedded safe data;
- `javascript:` / `data:text/html`;
- unsupported foreign content;
- excessive node/path/attribute lengths.

Regex sanitization is not sufficient.

## Dependency policy

Core protocol, validation, bundle and merge logic should remain first-party/dependency-light. Any third-party library introduced must have:
- compatible license;
- pinned version/lockfile;
- provenance record;
- known vulnerability scan;
- justification versus native/runtime APIs.
