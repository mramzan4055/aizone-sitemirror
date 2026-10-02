# Optional Local Live Link

## Product goal

Let a user keep Figma open and push fresh SiteMirror capture revisions into the same document without exporting/importing a file each time.

This is optional. Offline import remains the default and Community-safe profile.

## Security architecture

```text
SiteMirror desktop/local runtime
    bind: 127.0.0.1:47653 only
       |  authenticated revision messages
       |  ws/http loopback only
       v
Figma plugin UI (Live Link profile)
       |
       v
Figma plugin main -> same re-import planner
```

### Rules

- Bind only to `127.0.0.1`, never `0.0.0.0`.
- Use a randomly generated one-session pairing secret shown/approved by the user.
- Authenticate every message with session ID + monotonically increasing sequence + HMAC/signature derived from the pairing secret.
- Reject stale/replayed revision numbers.
- Cap message and bundle sizes before parsing.
- No arbitrary URL fetch command exists in the protocol.
- No remote hostname is accepted.
- No SiteMirror cloud relay is required.
- Do not send Figma document contents back to SiteMirror unless a narrowly scoped user-approved operation requires it.

## Plugin manifests

Maintain two explicit manifests/build profiles:

### Offline
`networkAccess.allowedDomains = ["none"]`

### Live Link
Allow only exact loopback endpoints such as:
- `http://127.0.0.1:47653`
- `ws://127.0.0.1:47653`

Figma requires reasoning for local/development servers in production `allowedDomains`; document the reason transparently.

## Message envelope

```json
{
  "protocol": "SMFIG_LIVE_LINK",
  "version": 1,
  "sessionId": "...",
  "seq": 14,
  "type": "REVISION_AVAILABLE",
  "projectId": "...",
  "revision": 42,
  "payloadHash": "sha256:...",
  "payload": {},
  "mac": "..."
}
```

## State machine

`DISCONNECTED -> PAIRING -> READY -> RECEIVING -> PREFLIGHT -> MERGE_PLAN -> APPLYING -> QA -> READY`

Any authentication, validation or integrity failure returns to a safe non-mutating state.

## UX

The plugin should show:
- exact paired SiteMirror project;
- last applied revision;
- whether local bridge is connected;
- pending conflicts;
- `Apply update` by default rather than unconditional auto-apply;
- optional auto-apply only for conflict-free revisions.

## Do not build Live Link before

- stable IDs work;
- Smart Update is tested;
- offline import passes fidelity gates;
- cancellation/rollback exists.
