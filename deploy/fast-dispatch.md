# Fast consultation dispatch

Fast dispatch uses PostgreSQL for offers, accepted bookings, payments, and history. Redis holds temporary presence, category and language membership, and the accept lease. PostgreSQL row locks and the accepted-offer unique index protect the final state even if Redis is unavailable.

## Staging

Use a separate PostgreSQL database and Redis service. Seed the staging database and use the manual payment gateway for synthetic bookings. Configure the API service:

```dotenv
FAST_CONSULTATION_DISPATCH=true
FAST_CONSULTATION_OFFER_TTL=180
REDIS_CLIENT=predis
BROADCAST_CONNECTION=reverb
REVERB_HOST=127.0.0.1
REVERB_PORT=18091
REVERB_SERVER_PORT=18091
REVERB_SCHEME=http
REVERB_PROXY_UPSTREAM=127.0.0.1:18091
```

Set `REDIS_URL` and `DATABASE_URL` from the **staging** services. Set `REVERB_APP_ID`, `REVERB_APP_KEY`, and `REVERB_APP_SECRET` as environment variables. Use a test app build configured for the staging URL and public Reverb app key. Keep the secret on the server. The Caddy site exposes WebSockets over the site's TLS connection and forwards `/app/*` to the internal Reverb port.

`deploy/operations.sh` starts separate Redis workers for assignments, real-time events, and offer deadlines. The periodic PostgreSQL sweep still retries pending orders and expires missed offers. Configure the Reverb port separately from the HTTP port.

## Checks before production rollout

- Verify two online staging lawyers can subscribe to their own private channels. Authorize subscribers using the existing Sanctum broadcast endpoint.
- Create and pay for a test instant order with the manual gateway. Verify one popup and one active offer with a three-minute deadline. Confirm an expired or rejected automatic offer moves to the next lawyer.
- Submit simultaneous accepts. Confirm PostgreSQL has one accepted offer and that repeating the winner's request returns the existing booking. The in-progress response is `409/OFFER_CLAIM_IN_PROGRESS`, and an offer for a different lawyer returns `409/OFFER_TAKEN` after acceptance.
- Repeat with Redis or Reverb stopped. Check the sweep and app polling fallback. Confirm that direct requests remain with the customer-selected lawyer and that paid pending orders stay intact.
- Measure payment verification request to socket receipt, then measure receipt to rendered popup on the phone. Collect repeated samples under normal usage before comparing p95 with the one-second target.

To roll back, set `FAST_CONSULTATION_DISPATCH=false` and redeploy. Existing persisted offer deadlines continue to apply. Database workers and the operations sweep take over new assignments. Leave Reverb enabled only if the normal database broadcast queue also has an active worker.
