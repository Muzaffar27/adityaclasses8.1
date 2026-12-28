# Classroom relay

Laravel remains the authority for memberships, student work, hand raises and board state. A group socket delivers refresh notifications and a separate joined-board socket carries transient pen strokes. No saved answers or diagrams pass through the relay. No classroom data is written to Durable Object storage. Use a separate Worker and secret for each environment. Never reuse the Workers AI token.

## Pilot

- The default Laravel configuration leaves the socket disabled. Existing HTTP polling continues when no tickets are available.
- For local verification, install miniflare 4 and ws 8 in a disposable directory, point NODE_PATH at its node_modules, then run `node classroom-worker/test.cjs`. Run `php artisan test --filter=ClassroomSocketTest` in the project app container.
- For an approved hosted pilot, create a separate Workers Free application with a SQLite-backed Durable Object and the binding in wrangler.jsonc. Restrict ALLOWED_ORIGINS to the exact test origins. The included hostname examples are for a future production environment. Configure a random secret of at least 32 bytes as CLASSROOM_SOCKET_SECRET in the Worker secret store and the pilot Laravel environment. Set CLASSROOM_SOCKET_URL to the pilot wss:// endpoint there. Keep credentials out of Vue, source control, shell history and logs.
- Laravel issues five-minute signed WebSocket subprotocols. Each renewal rechecks access. Exclude Sec-WebSocket-Protocol from request logs. A permission change can take up to five minutes to expire an already issued socket ticket. The save and read endpoints continue to enforce authorization independently.
- Verify private hand raises, board join, two-way strokes, saved marks after reload and automatic recovery with a disconnected client. Check Cloudflare usage and Hostinger request volume separately. The quota calculator allows for renewals every 260 seconds and a single two-person board, conservatively assuming no hibernation. Multiple groups, reconnects and extra board sockets increase connection counts.
- Disable by clearing the classroom URL and secret in Laravel and refreshing cached configuration. Existing tickets expire within five minutes. Close the Worker if immediate disconnection is needed. Saved classroom records need no migration or rollback.

The two-browser demo uses synthetic records. Production rollout, Cloudflare account usage monitoring and automatic quota thresholds are separate from these local tests.
