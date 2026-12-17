## [2.6.2] - 2026-12-15

### Bug Fixes

- UnrealUdb: UDB snapshot spool files are deletable on Windows. Cleanup restores write access to each read-only spool file before removing it, so closing a captured snapshot no longer logs `unlink(): Permission denied` / `rmdir(): Directory not empty` on every session link and no longer leaves the spool directory behind. A failed capture always cleans up its spool and rethrows the original error even if the rollback or the cleanup fails. Closing a snapshot removes only its own spool files. Linux behavior is unchanged (#207, #208). Thanks to @juanjiyo for reporting it.

### Security

- Update the locked Symfony packages from `7.4.24` to `7.4.27` (fixes the `symfony/security-core` advisories CVE-2026-149612 and CVE-2026-149627 reported by `composer audit`) and refresh the Composer dependencies within their existing constraints (`symfony/polyfill-*` `1.44.1`, `league/uri` `7.10.1`, `symfony/dotenv` `7.4.27`, `monolog/monolog`, `composer/semver`).

### Development

- Update PHPUnit to `13.5.4`, PHPStan to `2.4.0`, `phpstan/phpstan-phpunit` to `2.1.11`, Deptrac to `4.7.3` and DressCode to `1.4.2`.
- Fix the 9 PHPStan `--level=max` errors reported by PHPStan `2.4.0` (unreachable exit-status fallbacks in `ConsumerProcessManager`, stage matching in `UdbOclgView` no longer re-reads the nullable stage, a redundant assertion in `UnifiedHelpFormatterTest`) without suppressions or baseline entries.
- Fix the 21 DressCode `1.4.2` violations (blank lines between PHPDoc annotation groups) across 18 files.

## [2.6.1] - 2026-11-28

### Bug Fixes

- `docker/sync-env.sh` no longer re-appends a comment block of `.env` to `.env.local` on every container start: the `NICKSERV_PASSWORD_COMPLEXITY` comment no longer contains `=` or regex metacharacters, so it is not mistaken for a commented variable assignment. Repeated syncs with the repository `.env` leave `.env.local` unchanged.

## [2.6.0] - 2026-11-26

### Bug Fixes

- InspIRCd: SQUIT by SID or by name removes users on the split server and on every downstream server. Burst `SERVER` introductions are read with the 1206 grammar (`:<parent> SERVER <name> <sid> [burst=…] hidden=… :<desc>`).
- InspIRCd: Ares no longer advertises `CASEMAPPING=ascii` in its CAPAB; it links to networks with any casemapping and follows the one the remote announces.
- Netsplit users leave every channel through the same path as QUIT and KILL, so per-channel departure events are produced.
- The 2-second topic grace window is re-armed when a channel is rejoined with the same timestamp by a server that is still bursting (UnrealIRCd `EOS`, InspIRCd `ENDBURST` not yet received), so the split side's TOPIC cannot overwrite the stored topic after a netsplit heals, while a topic set right after an ordinary remote join is still saved.
- Service-issued KILL removes the user from local state inside the protocol `killUser()`, so no caller can leave a ghost user.
- UnrealUdb: end-of-burst nick protection no longer aborts when an identified IRCop receives an operclass; UDB record writes no longer detach NickServ's preloaded accounts. A failing protection chunk is logged and later chunks still run.
- End-of-burst and channel account lookups, account-id lookups, the netsplit last-seen update and the deferred channel-activity flush are split into bounded statements of at most 900 parameters (under SQLite's historic 999 limit); a failing activity chunk is logged and retried on the next flush.
- MEMO READ/DEL and GLINE DEL by index always act on the entry LIST showed, including entries created in the same second (id tiebreaker).
- Expired GLINE, MOTD and AKICK purges load batches of 100. A maintenance row that keeps failing (expired GLINE/MOTD, inactive or pending-deletion nickname, expired suspension) is logged and skipped, and a failing maintenance task no longer stops the remaining tasks of the cycle. Tasks can declare prerequisites: a task whose prerequisite failed is skipped for that cycle with a warning and retried on the next tick (inactive-channel expiry requires the channel-activity flush; expired-MOTD purge requires the MOTD counter flush).
- Inactive-channel expiry never drops a channel whose recorded activity has not been written to the database yet.
- The channel-activity flush tries every chunk and retries the rows of a failed chunk one by one. A row that keeps failing is logged and stays pending (its channel stays safe from expiry) without failing the flush; only when the database itself does not answer does the flush report the failure, so the inactive-channel purge is skipped for that cycle.
- NickServ maintenance stops a batch and fails the task when a drop or unsuspend closes the EntityManager, and reports failures after a committed drop accurately. Inactive purge, pending-deletion purge and suspension expiry continue each cycle after the last processed account, so rows that keep failing are retried on the next full sweep instead of blocking later rows.
- A failing debug-channel notice no longer keeps expired MOTDs or G-lines forever; a G-line row is kept only when its network removal fails.
- A server split loads each affected channel's ChanServ policy once and resolves only the departing members, so neither large netsplits nor small splits of very large channels stall the event loop. A split quit that fails is logged and the remaining split users still quit, so no ghost users are left in the network state.
- End-of-burst nick protection logs a failing user and keeps protecting the rest of its chunk; when a failure closes the EntityManager it stops with one error instead of failing every remaining user.
- Every configured root spelling (for example `Admin[,Admin{`) is kept and recognised.
- ChanServ rank enforcement on join and channel sync no longer stays disabled until reconnect when an end-of-sync listener fails: the remote-burst window closes on the new Irc `RemoteBurstEndedEvent`, published before any other end-of-sync work.
- UnrealUdb: a failed live record mutation clears the shared unit of work after rollback, so no entity is left with values the database no longer holds.
- IDENTIFY, OP/VOICE and the other manual rank commands, pending rank synchronizations and the ChanServ service-nick checks use the network's own casemapping (or UID) to pick network users and channels; the RFC 1459 fold applies only to registered identities.
- Rank enforcement no longer runs for continuation SJOIN/FJOIN lines during the burst on any protocol; the end-of-burst pass applies ranks after AKICK and NOJOIN.
- NickServ `FORBID` and ChanServ `FORBID` never drop or rewrite a registration that only shares its stored RFC 1459 key with the target under the network's casemapping (for example `Admin[` when forbidding `Admin{` on an ascii network); the command is refused with a message naming both. This also keeps root and IRCop accounts protected.
- The end-of-burst rank scope matches network channels with the negotiated casemapping, and AKICK patterns are folded once per rule per enforcement pass.
- On ascii-casemapping networks, channels whose names contain `[]\^` are found by their stored key again after UNSUSPEND (rejoin and mode restore), after restore and unsuspend (IRCOPONLY is re-applied) and in UnrealUdb channel sync (register, pending deletion, suspend, unsuspend). A MOTD pseudo-client no longer takes a registered nick that differs only by `[`/`{`.
- A QUIT, KILL or netsplit quit whose channel-departure listener fails no longer leaves the user in the network user and channel state; the remaining departures and the quit are still processed and the original error is still reported.
- Deferred ChanServ channel activity is never dropped: a row that fails on its own three flushes in a row is written once more with the current time; if that also fails it stays pending (so the inactive-channel purge keeps protecting the channel), a warning is logged once and the row is retried alone on later flushes instead of forcing its chunk to be retried row by row. Failures while the database is unreachable are not counted.
- NickServ purge and suspension-expiry tasks retry first a nick whose processing failed because the EntityManager closed, instead of skipping it until the next sweep. End-of-burst protection on a closed EntityManager reports the real number of users left unprotected and warns how many last-seen updates were not saved.
- Auto-identification compares the identified nick with the account under the negotiated casemapping, so on ascii networks a user identified as `nick[` is not accepted for account `nick{`.
- NickServ inactive/pending-deletion purge and suspension expiry no longer retry forever a nick whose processing closes the EntityManager: after 3 consecutive such failures it is logged and skipped until the next sweep, so later nicks are processed.
- NickServ purge and unsuspend maintenance count a closed-EntityManager failure toward the 3-attempt skip only while the database still answers, so a database outage never skips a healthy nickname or leaves an expired suspension in force. The retry budget is shared by the three tasks.
- End-of-burst nick protection resets a closed EntityManager once and keeps protecting the remaining burst users; it stops with an error only if the EntityManager closes again or cannot be reset.
- ChanServ inactive-channel, pending-deletion and expired-suspension maintenance no longer let one channel that always fails block every later channel: the failure is logged and the channel is skipped until the next sweep; a failure that closes the EntityManager is skipped after 3 consecutive cycles only while the database still answers. The pending-deletion purge no longer reads the channel id after the drop removed it.
- Deferred channel activity that still cannot be written after its warning is warned about again every 100 consecutive failures.
- A server delink always publishes its "delink finished" event, even when a "delink started" listener fails, so ChanServ's split departure batch is always closed.
- MOTD pseudo-clients follow the negotiated casemapping: on ascii networks `Bot[` and `bot{` are two pseudo-clients (one under rfc1459).
- A closed EntityManager (for example after a failed REGISTER or IDENTIFY write) is reset before the next IRC line is processed, not only at the next maintenance tick.
- Expired G-line, MOTD and AKICK purges handle at most 10 batches of 100 per maintenance cycle and continue on the next cycle, so a mass expiry no longer blocks the event loop.
- After resetting a closed EntityManager during end-of-burst protection, the user whose protection closed it is skipped instead of retried, and the last-seen activity of the users already handled in that chunk is saved again on the fresh manager.
- NickServ and ChanServ maintenance: a row skipped after exhausting its closed-EntityManager budget no longer gets a fresh 3-cycle budget every sweep; in later sweeps it gets one attempt and is skipped at once if it fails again. ChanServ counts these failures per channel, so another channel succeeding no longer resets the count. The skip handling lives in one budget class per service.
- When an automatic channel unsuspension is saved but a follow-up step fails (UDB record removal, network restoration), it is reported as such and the unsuspension event is dispatched again in up to three later cycles.
- A failing server-delink start listener is logged and every split user still quits; the delink finished event still always follows.
- MOTD pseudo-client state is discarded when the network link is lost, so MOTD pseudo-clients are introduced again on the new link.
- Retrying a failed post-unsuspension step only re-runs the UDB and network restoration (the event carries `isRetry`); it no longer writes a duplicate UNSUSPEND history entry or repeats the debug-channel notice. Pending retries are loaded with one query per cycle.
- End-of-burst protection re-saves a chunk's last-seen activity when its own activity save closed the EntityManager, and blames and skips a user only when the EntityManager was open as that user's protection began.
- The NickServ and ChanServ maintenance retry budgets keep a row's exhausted mark after a row-specific failure and move a remembered row to the newest position whenever it fails again, so the bounded memory forgets rows that stopped failing first.
- The expired AKICK purge logs removals only after the delete succeeds, with a warning carrying the actual count when fewer entries were deleted than read.
- When a quitting user's channel departure and the quit itself both fail, the departure failure is logged instead of being lost.
- A maintenance task whose database error closed the Doctrine EntityManager no longer makes every later database-backed task fail until restart: the scheduler resets a closed EntityManager, with a warning, at the start of each cycle and after each failed task.
- When the MOTD bot nick is a registered nickname, the user holding it is no longer renamed to a Guest nick; the MOTD pseudo-client is skipped as before.
- `AKICK #channel CHECK nick` skips and logs corrupt stored masks instead of failing.
- `VHOST UNFORBID` with different letter casing also removes the cached forbidden pattern on case-insensitive database collations.
- IRC uplinks configured with an IPv6 address (for example `::1`) connect; the address was previously rejected as an invalid URI.
- When an uplink hostname resolves to several addresses, each attempt gets an equal share of the time left, so an address that never answers no longer uses up the whole connect timeout before the next one is tried. DNS resolution and connect retries also stay within the connect timeout.
- When the connect timeout ends, the error keeps the earlier failure reasons (for example `connection refused`) or says `no connection within N seconds` (`TLS handshake did not complete within N seconds` when TCP connected), instead of only "The operation was cancelled".

### Behaviour Changes

- Since #164, a plain JOIN evaluates only the joining member's rank; other members' excess ranks are reconciled at the next full synchronization.
- Since #166, `+r`/`+P` registration modes are reconciled once after all burst pages, and the ChanServ end-of-burst pass runs before OperServ G-line enforcement.
- Since #172, NickServ `INFO` and `LIST` show the registration date as "last seen" for nicknames that have never been online, instead of "never seen".
- Expired GLINE, MOTD and AKICK purges process rows in expiry order.
- NickServ, ChanServ, MemoServ and OperServ compare nicknames and channel names with the casemapping the IRCd negotiates: on `ascii` networks `Foo[` and `Foo{` are different users and channels, on `rfc1459` networks they are the same. Stored lookup keys use the RFC 1459 fold, so a name whose RFC 1459 form is already registered cannot be registered again. AKICK matching follows the negotiated casemapping, so ChanServ agrees with the IRCd ban (no kick loop on `ascii` networks), and NickServ `INFO` shows the owner view only to the holder of an equivalent nickname. NickServ and ChanServ `LIST` sort by the folded key.

### Performance

- Batch NickServ, ChanServ, MemoServ, and OperServ database lookups during end-of-burst synchronization, netsplits, history/inbox listings, and operator/G-line queries to eliminate N+1 query patterns.
- Cache operator permission snapshots, forbidden vhost patterns, active MOTDs, registered channel names during burst, and per-IRC-line lookups; defer ChanServ channel-activity writes and batch AKICK usage updates.
- Evaluate ChanServ ranks only for affected joining/departing members, reconcile burst channel policies in pages, and coordinate end-of-burst reconciliation (`RemoteBurstEndedEvent`).
- Bound maintenance sweeps in batches, clear the Doctrine identity map between batches, project registered nicknames as scalar arrays in DQL, and use bulk DQL deletes for expired G-line, MOTD, and AKICK purges.
- Add database indexes for maintenance, email search, channel-founder, AKICK expiry, channel history, memo-ignore, and channel list mode queries (`Version20261111000001`).

### Improvements

- Revolt 1.1 uses PHP 8.6's IoPoll driver with epoll on supported Linux systems.
- Plain and TLS IRC uplinks use TCP keepalive and `TCP_USER_TIMEOUT` to detect a silently lost link in about two minutes, also when data is waiting for acknowledgement. `TCP_USER_TIMEOUT` needs `ext-sockets`.

### Security

- Update all 23 Symfony packages to `7.4.24` (alongside `doctrine/migrations` `3.10.0` and updated Composer dependencies), resolving 10 Symfony security advisories across `symfony/doctrine-bridge`, `symfony/framework-bundle`, `symfony/http-kernel`, `symfony/mailer`, `symfony/routing`, and `symfony/security-core`.

### Upgrade

- Back up the database and run the migrations (`doctrine:migrations:migrate`) before starting services:
  - `Version20261111000001` adds the `registered_nicks.email_search_key` generated column (`LOWER(email)`), creates `migration_172_last_seen_backup`, backfills `last_seen_at` from `registered_at` where `last_seen_at` is `NULL`, adds indexes across `registered_channels`, `registered_nicks`, `channel_akick`, `channel_history`, and `memo_ignores`, and drops `idx_name_lower` on `registered_channels`. Index creation and table alterations can lock tables; plan maintenance accordingly.
  - `Version20261114000001` rewrites `registered_nicks.nickname_lower`, `registered_channels.name_lower` and `service_nick_reservations.nickname_lower` with the RFC 1459 fold. It aborts without changing anything when two registered nicknames or two channels differ only by `[]\^` versus `{}|~`, and lists the conflicting names; drop or rename one of each listed pair before upgrading.
- Production IRC logs now default to `info` and no longer include per-line debug traffic. Set `IRC_LOG_LEVEL=debug` to restore redacted incoming line logs.
- PHP 8.6 or later is required. The Docker base image is now `php:8.6-cli-trixie` and includes `ext-sockets`; install `ext-sockets` on bare-metal hosts too. To roll back the event-loop driver, set `REVOLT_DRIVER=Revolt\EventLoop\Driver\StreamSelectDriver` as a real process or container environment variable; Revolt reads it with `getenv()`, so an entry in `.env` or `.env.local` has no effect.
- On PHP 8.6, `trim()` also strips form feed (`\f`), so a form feed around command arguments, G-line masks, vhosts or SJOIN entries is now removed like other whitespace. Raw IRC lines keep the previous character list.

### Development

- DressCode replaces PHP-CS-Fixer for coding standards. The `composer cs-check` and `composer cs-fix` commands are unchanged.
- The required CI status check is renamed from `PHP 8.5 — Lint, CS & Tests` to `PHP — Lint, CS & Tests`; update branch protection to require the new name.
- The tracked OpenCode configuration (`.opencode/opencode.json`, the IRC MCP autostart plugin and `mcp.env.example`) is removed; only `.opencode/.gitignore` remains.

## [2.5.0] - 2026-11-06

### Features

- Centralize live global runtime settings in a common `service_settings` table with JSON payloads and consumer-owned typed ports.
- Add persistent NickServ registration modes (`REGMODE TOKEN` / `REGMODE DIRECT`), rescue credentials, and IP rate-limiting.
- Add ChanServ channel registration approval workflow (`REGMODE DIRECT` / `REGMODE MANUAL`, `APPROVE`, `REJECT`), quota exemptions, and distinct auditing.
- Add operator `SAREGISTER` commands for NickServ and ChanServ to register nicknames and channels on behalf of users with administrative overrides.
- Add NickServ `SASET MODES` to persist and automatically apply user modes upon identification, with capability-aware discovery for InspIRCd and UnrealIRCd / UnrealUdb.
- Enforce configurable new-password policy (minimum length and optional complexity) across services while exempting rescue passwords, with localized guidance in all 14 supported languages.
- Enhance ChanServ `AKICK` with `CLEAR`, `VIEW`, and `CHECK` subcommands, usage counters, last used timestamps, and a `SET VERBOSE {ON|OFF}` channel setting.
- Make ChanServ `AKICK LIST` read-only to prevent side-effect enforcement during listings.
- Add ChanServ `UNBAN` command to remove matching channel bans for a mask or user.
- Add MemoServ `DEL ALL` support, live notice delivery on message arrival, and generalized sender snapshots for decision memos.
- Add OperServ `BADMAIL` command to manage and enforce global blocked email domain policies across NickServ and ChanServ registrations.
- Introduce theme-driven IRC presentation styles (`PresentationStyle`, `Role`, `Fragment`) across service responses.
- Implement pure service argument validation grammar with contextual syntax across NickServ, ChanServ, MemoServ, and OperServ.
- Add explicit NickServ and ChanServ `HISTORY` recording policies for administrative and lifecycle actions.
- Include author credits and official website in CTCP `VERSION` responses and service announcements.

### Bug Fixes

- Match ChanServ AKICK masks using only `*` and `?` wildcards; brackets and backslashes are literal, so previous fnmatch character classes no longer apply. Skip and log invalid stored rules during enforcement.

- Enforce maximum socket line buffer limits and handle fragmented line delivery safely.
- Redact credentials, rescue tokens, and link passwords in error logs and diagnostics.
- Preserve InspIRCd native channel timestamps, key conflict resolution, and required link capabilities.
- Harden UnrealUdb session locking, snapshot reconciliation, topic locks, and SJOIN owner prefix parsing.
- Unify compact command syntax across all commands with sub-options in all 14 supported languages.
- Preserve database schema identifier quoting and normalize DBAL 4.5 introspection compatibility.

### Upgrade

- Back up the services database and run database migrations (`doctrine:migrations:migrate`) before starting services to apply new tables and schema updates (`Version20261021000001` through `Version20261101000001`).
- Check `.env.dist` and configure optional password complexity or registration mode defaults as needed.

## [2.4.1] - 2026-10-12

### Bug Fixes

- Redact complete channel mode values in UDB wire logs, RAW command logs and audit records, including embedded channel keys, without changing transmitted values.
- Align UDB validation with native channel mode restrictions, typed access values (including NONE and explicit strings), K-line insertion versus subtree deletion, and native spamfilter target ordering. Preserve stored value kinds and bytes, reject NUL strings, and fail closed on invalid stored records.
- Accept native HEL propagator selectors, including `?`, while preserving direct-peer authorization and handshake confirmation requirements.
- Retain bounded provisional UDB mutations before inventory arrives, bind them atomically to the snapshot identity, and prune snapshot-covered entries without retries. Preserve import deadlines, durable acknowledgement rules and the authenticated promotion barrier.

## [2.4.0] - 2026-10-11

### Improvements

- Align UnrealUdb with the strict native UDB 4 contract: HEL 4, explicit typed values, canonical logical checksums, consistent snapshots and correlated durable ACKs.
- Preserve imported origin and mutation checkpoints; retain stream identity on reconnect and use a fresh epoch with reconciliation after process restart.

### Upgrade

- Back up the services database and apply `Version20261011000001` before starting services to upgrade typed records and staged-generation/checkpoint storage.
- The substituted UDB contract is no longer supported; no compatibility fallback is provided. Deploy the matching native UDB 4 module.

## [2.3.1] - 2026-10-03

### Improvements

- Color only the NickServ and ChanServ expiration warning icons red, leaving localized notice labels and prose uncolored.
- Group NickServ and ChanServ IRCop `DROP`/`RESTORE` commands under localized deletion and restoration headings; keep ChanServ `NOEXPIRE` under channel management.

## [2.3.0] - 2026-09-29

### Features

- Redesign NickServ, ChanServ, MemoServ, and OperServ HELP with functional command groups and localized guidance in all 14 supported languages.
- Hide restricted commands from general and direct HELP lookups without changing command execution authorization.

## [2.2.2] - 2026-09-27

### Performance

- Index NickServ `WHOIP` IP lookups while preserving all matching nicknames and their order.
- Optimize exact and prefix searches for NickServ and ChanServ `LIST` with database-specific indexes, preserving existing matching, Unicode behavior, totals, and pagination.

### Upgrade

- Apply migrations `Version20260927000001` and `Version20260927000002` before starting services to install the `WHOIP` and `LIST` indexes.
- Index creation can lock tables; schedule the upgrade accordingly and maintain an operator-managed database backup.
- Keep the migration-owned `LIST` expression indexes and virtual columns; do not rebuild them with `doctrine:schema:update`. Restore the previous code before reverting these migrations.

## [2.2.1] - 2026-09-27

### Bug Fixes

- Show one localized heading for NickServ `WHOIP` matches followed by one plain nickname per line, instead of repeating the result label for every nickname.
- Simplify NickServ `HELP WHOIP` by removing the redundant permission note and inline syntax/example, while keeping one shared syntax footer in every supported language.

## [2.2.0] - 2026-09-26

### Features

- Add NickServ IRC operator `WHOIP <ip>` to find every nickname matching the exact stored last identified IP, with a dedicated permission and audited match count.
- Add paginated IRC operator `LIST <pattern> [page]` to NickServ and ChanServ with strict `*` matching, stable pagination, and registration/activity details.
- Add ChanServ `SET PRIVATE {ON|OFF}` to restrict channel information to the founder, users with `ACCESS`, and IRC operators.
- Refine ChanServ `INFO` to list only enabled options and present URL/email after the latest topic details.

### Bug Fixes

- Register ChanServ `IRCOPONLY` in command routing and permission-filtered `HELP`, and document the `chanserv.ircoponly` permission assignment in OperServ.
- Preserve configured production Docker mounts and startup configuration; fix environment-key synchronization failures and stop logging generated secret prefixes.

### Maintenance

- Deploy tested `main` commits through an isolated GitHub Actions runner and a protected host executor, after PHP quality checks and the SQLite, MariaDB, and PostgreSQL migration matrix pass.
- Keep deployment configuration outside release checkouts, with an explicit production host-network override and readiness checks after startup.
- Update Composer development tooling (PHP-CS-Fixer, PHPStan, PHPStan-PHPUnit, and PHPUnit) and locked dependencies.

### Upgrade

- Apply migration `Version20260926000002` before starting services to add the ChanServ privacy setting.
- Automatic deployment does not create database backups; operators must manage database protection separately.

## [2.1.0] - 2026-09-26

### Features

- ChanServ `IRCOPONLY` protects registered channels for authorized IRC operators across all supported protocols.
- UnrealUdb projects `SECURE_OPS` from ChanServ `SET SECURE` and `OPER_ONLY` from `IRCOPONLY`.
- NickServ `SET` has a shorter description in all supported languages.

### Upgrade

- Apply the new `ircop_only` database migration before starting services.
- Use UDB revision `0032fb5` or newer for the `SECURE_OPS` and `OPER_ONLY` channel option bits.

## [2.0.1] - 2026-09-23

### 🐛 Bug Fixes

- *(unreal-udb)* Correct UDB MANIFEST structural node count to prevent redundant C/N transfers and mode/topic churn

## [1.0.0-alpha] - 2026-06-06

### 🚀 Features

- Scaffold DDD directory structure for IRC services
- *(domain)* Add core IRC domain layer
- *(application)* Add IRC client and connect use case
- *(infrastructure)* Add socket connection and multi-protocol handlers
- *(ui)* Add irc:connect console command
- *(config)* Add IRC link environment variables and wire DI parameters
- *(cli)* Make irc:connect arguments optional with .env fallbacks
- *(logging)* Add structured logging with 30-day rotating log files
- Track network users and channels from IRC protocol messages
- *(nickserv)* Implement NickServ service with modular command architecture and i18n
- *(nickserv)* Enforce nick protection on NICK changes to registered nicks
- *(nickserv)* Refactor HELP with intro, short descriptions and SET sub-options
- *(nickserv)* Improve HELP formatting, ordering, sub-option drill-down and colors
- *(nickserv)* Skip re-identify if already authenticated; kill ghost on IDENTIFY
- *(nickserv)* Record quit message with IRC origin; fix quit-tracking for nick changes
- *(nickserv)* Detect already-identified sessions and inform user
- *(nickserv)* Nick lifecycle states, maintenance scheduler, VERIFY/RESEND/STATUS
- *(nickserv)* Implement two-step email change with token validation
- Real email sending for NickServ and SQLite as default DB
- *(irc)* Sync channel state from MODE, TOPIC (Unreal) and FJOIN, FMODE, LMODE, FTOPIC (InspIRCd)
- *(nickserv)* Add SET VHOST for custom virtual host
- *(nickserv)* Integrate Symfony Security Core for authorization
- *(nickserv)* STATUS shows connection/identification state and INFO shows reason for suspended/forbidden
- *(nickserv)* Throttle RESEND with configurable minimum interval
- *(messenger)* Add async queue for maintenance and email, lifecycle-bound consumer
- *(messenger)* Dedicated email queue and delay via middleware
- *(mail)* Use network name as email sender display name
- *(nickserv)* Enforce unique email per account (one email per nickname)
- *(nickserv)* Throttle REGISTER by host/IP and fix InspIRCd UID parsing
- *(maintenance)* Dedicated log channel, EOS gate, and extended cycle logging
- *(nickserv)* Add timezone for date display (INFO) and SET TIMEZONE
- *(nickserv)* Timezone help, central date formatting, and throttle fix
- *(nickserv)* Add IDENTIFY lockout after repeated failed attempts
- *(nickserv)* Add maintenance task to prune stale in-memory registries
- *(irc)* Clean up user state on server delink (SQUIT)
- *(nickserv)* Add vhost support and abstract server SID
- *(nickserv)* Add vhost support with protocol-specific builders
- *(nickserv)* Vhost validation, configurable suffix and unique constraint
- *(nickserv)* Add RECOVER command and Helper SecureToken/EmailMasker
- *(nickserv)* Add inactivity expiry for registered nicknames
- *(nickserv)* Add SET MSG ON|OFF for NOTICE vs PRIVMSG preference
- *(protocol)* Add channel service actions and mode support for ChanServ
- *(chanserv)* Add ChanServ module
- *(ChanServ)* Defer topic persistence to DB until channel sync completed
- *(ChanServ)* Apply channel setup (+r, MLOCK, topic) only on link or when channel was empty
- *(chanserv)* Update channel last used on join and leave (PART/KICK/QUIT)
- *(ChanServ)* Allow DEOP, DEVOICE, DEHALFOP, DEADMIN on self when user has access
- *(chanserv)* Send ENTRYMSG notice on user join
- *(nickserv,chanserv)* Unify HELP design and improve command descriptions
- *(chanserv)* SET optional value, founder/successor rules, INFO order, founder email
- *(chanserv)* Add DELACCESS command to remove own access from channel
- *(nickserv)* Add channel list to INFO command for identified users
- *(chanserv)* Add max channels per nick limit
- *(chanserv)* Add cooldown between channel registrations
- *(chanserv)* Add channel expiration by inactivity (default 45 days)
- *(chanserv)* Add MEMOREAD and MEMOCHANGE to LEVELS for MemoServ
- *(memoserv)* Add MemoServ memo service for nicknames and channels
- *(memoserv)* Add message length limit, cannot send to self, notify recipient if online
- *(memoserv)* Use message/mensaje in user-facing strings, translate service disabled, update ignored copy
- *(memoserv)* LIST shows sender nick in blue and date per line
- *(memoserv)* Notify pending messages on NickServ identify
- *(memoserv)* Add configurable ignore list limit per nick and channel
- Add tests and tooling for code coverage
- *(ChanServ)* Introduce ChanServDispatchPort for testability
- Add tests to improve coverage (ChanServ, MemoServ, NickServ)
- Add HELP command for OperServ
- *(OperServ)* Add protected roles migration and show role description in ROLE LIST
- *(chanserv)* Add AKICK command with dangerous mask protection
- *(chanserv)* Protect users with access from AKICK
- *(chanserv)* Improve ACCESS LIST output format
- *(chanserv)* Improve AKICK LIST output format
- *(chanserv)* Update AKICK list format to remove colon and dash
- *(chanserv)* Remove AKICK ENFORCE subcommand and make ban application burst-aware
- *(chanserv)* AKICK ADD now kicks matching users from channel
- *(chanserv)* Enforce AKICKs after burst completion
- *(services)* Reserve service nicks before bot introduction
- *(services)* Dynamic service nickname registry for configurable bot names
- *(chanserv)* Add +P (permanent) channel mode support for registered channels
- *(ctcp)* Add CTCP VERSION response with ASCII art tribute
- *(chanserv)* Add LEVEL_UNREGISTERED (-1) for non-identified users
- *(security)* Add unified permission voters infrastructure for IRCOP commands
- *(security)* Add PermissionProviderInterface and per-service permission classes
- *(operserv)* ROLE PERMS LIST now shows assigned and available permissions
- *(operserv)* Implement IRCOP role mode synchronization on role changes and user de-identification
- Add NickDropEvent cleanup subscribers for ChanServ and OperServ
- Add migration to make channel_akick.creator_nick_id nullable
- *(operserv)* Show permission descriptions in ROLE PERMS LIST
- *(operserv)* Add ROLE VHOST command for forced vhost patterns
- *(OperServ)* GLOBAL allows service nick, pseudo-client disconnects after message
- *(OperServ)* GLOBAL uses existing service UID instead of creating pseudo-client
- *(OperServ)* GLOBAL accepts service name without mask, updates help
- *(OperServ)* Add debug action logging to GLOBAL command
- *(OperServ)* GLOBAL-specific debug message format
- *(audit)* Add automatic IRCop command audit logging system
- *(nickserv)* Add IRCop HELP section with permission filtering and USERIP command
- *(nickserv)* Add SUSPEND command with automatic rename for IRCops
- *(nickserv)* Add RENAME IRCop command
- *(nickserv)* Add DROP IRCop command and refactor nick cleanup
- Add Docker containerization with automatic config sync
- *(nickserv)* Prevent registration of nicks starting with guest prefix
- *(nickserv)* Allow IRCops to drop pending nicks
- *(nickserv)* Add FORBID/UNFORBID commands with NickTargetValidator refactoring
- *(nickserv)* Apply SQLINE/QLINE on FORBID and remove on UNFORBID
- Add nickserv.set permission for IRCops
- *(nickserv)* Add FORBIDVHOST command for IRCops
- *(nickserv)* Add SASET command and per-service debug notifications
- *(nickserv)* Add NOEXPIRE command for IRCops
- *(nickserv)* Add HISTORY command for tracking nickname actions
- *(nickserv)* Show last connection IP/host in INFO for IRCops
- *(chanserv)* Add DROP command with IRCop permission integration
- *(chanserv)* Add channel suspension domain model
- *(chanserv)* Add SUSPEND/UNSUSPEND commands and enforce suspension
- *(operserv)* Resolve permission descriptions from each service's translation domain
- *(chanserv)* Log UNSUSPEND to debug notifier on channel unsuspend
- *(chanserv)* Add suspension notice and unsuspend reason translations
- *(chanserv)* Add forbidden channel domain model
- *(chanserv)* Add FORBID/UNFORBID commands and application services
- *(chanserv)* Add forbidden channel enforcement subscribers and protocol support
- *(chanserv)* Add FORBID/UNFORBID translations (en/es)
- *(chanserv)* Add level_founder permission and forbidden channel enforcement
- *(chanserv)* Add allowsForbiddenChannel() to commands that operate on forbidden channels
- *(chanserv)* Add usesLevelFounder() to ChanServCommandInterface and all handlers
- *(chanserv)* Add level_founder audit dispatch with decodeIp() in ChanServService
- *(chanserv)* Add option/value/founder_action formatting to ChanServDebugNotifier
- *(chanserv)* Add debug translations for level_founder audit (en+es)
- *(chanserv)* Add NOEXPIRE IRCop command for channels
- *(chanserv)* Add HISTORY IRCop command for channel audit trail
- Make history view limit configurable and change Extra format to arrow
- *(chanserv)* Add CLEARUSERS IRCop command to kick all users from a channel
- *(chanserv)* Add CLEARACCESS IRCop command to clear channel access list
- *(chanserv)* Add channel drop subscriber to cascade delete access entries
- *(inspircd)* Add InspIRCdCapab VO and ChannelModeSupportFactory
- *(inspircd)* Parse remote CAPAB to build dynamic channel mode support
- *(docker)* Improve build with dynamic UID, pcntl extension and config validation
- Add OperServ RAW command for sending raw IRCd protocol lines
- *(docker)* Add MariaDB/MySQL support with pdo_mysql extension
- *(operserv)* Restrict HELP to IRCops and reorder GLOBAL before RAW
- *(antiflood)* Add command rate limiting with single lockout notice
- *(antiflood)* Log blocked users to IRCops debug channel
- *(oper)* Add MOTD command with ADD/DEL/LIST/CLEAN and on-connect delivery
- *(irc)* Per-service per-protocol umodes for service introduction
- *(i18n)* Add 12 new languages bringing total to 14
- *(i18n)* Add 72 translation files for 12 new languages
- *(nickserv)* Allow SET LANGUAGE for unregistered users via temporary session
- *(i18n)* Display one language per line in SET LANGUAGE help output
- *(nickserv)* Add preferred language to INFO output and realign all INFO labels across 14 languages
- *(operserv)* Track MOTD delivery counts
- *(nickserv,chanserv)* Add recoverable manual DROP with configurable grace period

### 🐛 Bug Fixes

- *(config)* Remove abstract tag from AbstractProtocolHandler in services.yaml
- *(protocol)* Correct UnrealIRCd 4.x+ handshake to avoid LINK_OLD_PROTOCOL
- *(protocol)* Handle PING/PONG and EOS to keep server link alive
- Add DEFAULT_URI to silence symfony/router framework warning in CLI
- *(nickserv)* Resolve circular dependency, SVSLOGIN, burst protection and misc bugs
- *(i18n)* Correct parameter wrapping and IRC formatting in translations
- *(nickserv)* Use SVS2MODE +r for authentication and fix UnrealIRCd integration
- *(nickserv)* Correct IRC color bug, mandatory IDENTIFY nick, hide passwords in logs
- *(nickserv)* Translate KILL reason using target language; include source nick
- *(irc)* Inject MaintenanceScheduler into IRCClientFactory
- Remove readonly from mutable in-memory registries
- *(nickserv)* Show 'now online' only when user is identified (+r)
- *(nickserv)* Enforce nick protection on nick change and hide email/vhost when not identified
- *(irc)* Update in-memory user nick in repository on nick change
- *(nickserv)* Nick protection on /nick and after IDENTIFY
- Skip nick protection when UID is in identified session registry
- *(config)* Use parameter for MAILER_SEND_DELAY_SECONDS env default
- *(cli)* Handle SIGHUP so consumer is stopped when terminal is closed
- *(messenger)* Apply email delay only in consumer, not when dispatching
- Apply +r locally after IDENTIFY/VERIFY so SET and STATUS see user as identified
- Build listener map in method to avoid readonly property modification
- *(nickserv)* Clear vhost when user loses +r (e.g. on nick change)
- *(nickserv)* Apply or clear vhost on IDENTIFY to another account
- *(nickserv)* Clear vhost for non-identified users on burst/join
- *(ChanServ)* Only send NOTICE to channel if it exists and has at least one user
- *(ChanServ)* SECURE strips excess rank so user keeps only max allowed by access level
- *(NickServ)* Skip CHGHOST when requested host equals current display host
- *(NickServ)* Always send vhost clear on de-identify
- Add missing ChannelLevel import in OpCommand handler
- *(chanserv)* SECURE min level for rank grant, sender > target for rank removal, translate insufficient access
- *(chanserv)* Avoid double parentheses in MLOCK no-modes message
- *(chanserv)* Sync Core channel state when services send MODE for MLOCK
- *(chanserv)* Strip all prefix ranks above desired on founder change and sync
- Remove unused imports in InfoCommand and fix docblock formatting
- Move CHANSERV_INACTIVITY_EXPIRY_DAYS to ChanServ section in .env
- *(memoserv)* Flush single memo entity in repository save
- *(tests)* Resolve PHPUnit 13 deprecations (with without expects, any())
- *(tests)* Add expects for ChannelServiceActionsPort in ChanServTopicSyncSubscriberTest
- *(tests)* Replace expects(any()) with concrete counts to fix PHPUnit 13 deprecations
- Remove PHPUnit Notices in NickServBotTest by using stubs
- Move already_admin and role_changed to correct YAML nesting level
- Show OperServ commands only to ROOT users in HELP
- Update translations header format to match other services
- Align OperServ translations with ChanServ/NickServ format
- Use isRoot() instead of isOper for OperServ HELP access check
- Apply SECURE strip on channels synced via SJOIN
- Inject %bot% placeholder in all translation calls
- Remove unsupported source attributes from phpunit config
- Skip vhost clear when user has no custom vhost set
- *(chanserv)* Allow nick-specific AKICK masks with fewer than 4 chars
- *(i18n)* Use translation key for 'No reason' in AKICK notice
- *(chanserv)* Change AKICK ADD argument order
- *(chanserv)* Remove 'never' from AKICK expiry, use '0' for permanent
- *(test)* Make RegisterThrottleRegistry test deterministic
- *(test)* Remove flaky timing test, use deterministic test instead
- *(chanserv)* Treat invalid expiry as reason, not as permanent
- *(chanserv)* Require valid expiry format if argument provided
- *(tests)* Update AkickCommand tests after ENFORCE removal
- *(chanserv)* Replace expired AKICK instead of rejecting
- Add missing mock expectations to eliminate PHPUnit notices
- *(mlock)* Preserve +P (permanent) channel mode during MLOCK enforcement
- *(mlock)* Conditionally preserve +r and +P modes based on IRCd support
- *(chanserv)* Check if +r already present before sending MODE
- *(di)* Use correct service names for authorization in OperServ
- *(operserv)* Only apply missing IRCOP modes on identify
- *(operserv)* Update local NetworkUser state after applying/removing IRCOP modes
- *(operserv)* Dispatch NickIdentifiedEvent on auto-identify
- Show 'unknown' for AKICK creator when nick is dropped
- *(operserv)* Expose KILL permission in OperServIrcopPermission
- *(voter)* Use lowercase dot notation for IRCOP permissions
- *(nickserv)* Respect forced vhost from IRCop roles over personal vhost
- *(nickserv)* Prevent double vhost application during IDENTIFY
- *(operserv)* Restore personal vhost when forced vhost removed from role
- *(tests)* Use expects() with with() in mocks to avoid PHPUnit deprecations
- *(nickserv)* Update NetworkUser vhost state after sending CHGHOST
- *(operserv)* Allow GLINE masks with specific user and wildcard host
- *(OperServ)* GLOBAL command now includes sender in broadcast
- *(config)* Remove serviceNicks argument from GlobalCommand service definition
- *(OperServ)* GLOBAL detects service nickname in mask format
- *(OperServ)* Debug message format for commands without duration
- *(OperServ)* Use generic debug format with prefixed reason
- *(OperServ)* Use translations for debug reason prefix
- *(chanserv)* Apply +r (registered) mode on channel registration
- *(test)* Remove AllowMockObjectsWithoutExpectations from OperServCommandListenerTest
- *(test)* Update HelpFormatterContextAdapterTest for new constructor signature
- *(nickserv)* Implement AuditableCommandInterface in USERIP for proper audit logging
- *(test)* Add tests for getIrcopCommands() and hasIrcopAccess() methods
- *(test)* Achieve 100% coverage for HelpFormatterContextAdapter and fix race conditions
- *(test)* Separate HelpFormatterContextAdapterIrcopTest to achieve 100% coverage
- *(chanserv)* Exclude +P permanent mode from MLOCK capture
- Kick unauthorized users from IRCOPS_DEBUG_CHANNEL during burst
- *(i18n)* Align column spacing in STATUS suspended_until translation
- *(i18n)* Rename 'Suspendido hasta' to 'Fecha fin' in STATUS/INFO translations
- *(i18n)* Align columns and normalize whitespace in nickserv.es.yaml
- *(tests)* Use createStub for dependencies without expectations
- Pass %bot% placeholder to email subject translations
- *(mail)* Use %bot% placeholder instead of %nickserv%/%chanserv% in emails
- *(nickserv)* Remove 'manual drop' reason from DROP command audit
- *(audit)* Only dispatch IRCop command event when auditData is not null
- *(tests)* Add full audit properties coverage in service tests
- Remove duplicate 'protection' key in translation files
- Use reason field in IrcopAuditData for FORBID command
- Pass nickname to protection.nick_forbidden translation
- Handle forbidden nicks during burst by integrating into NickProtectionService
- Restore HELP translations and fix IRCop vhost bug
- SET command should not be oper-only
- Remove duplicate footer in IRCop commands section
- Prevent SET VHOST for users with forced vhost from IRCop role
- Change 'tu cuenta' to 'tu nickname' in Spanish translations
- Replace remaining 'account' with 'nickname' in translations
- *(nickserv)* Use 'option' key in NOEXPIRE audit data
- *(nickserv)* Show option in debug message for toggle commands
- *(chanserv)* Restore channel modes on unsuspend by running maintenance synchronously
- Always log DROP actions to debug notifier, not only manual drops
- Use IRC_SERVER_NAME as operator in maintenance tasks instead of wildcard
- *(chanserv)* Forbid level_founder bypass on forbidden channels and add missing translation key
- Keep 'Extra' label with orange arrow in history format
- InspIRCd S2S link protocol implementation
- Replace SVS2MODE/SVSMODE with InspIRCd-native METADATA and MODE commands
- *(inspircd)* Correct InspIRCd 4.x protocol handling for UID, METADATA and vhost
- Use hrtime instead of time() for sleep assertion in EmailDelayMiddlewareTest
- *(inspircd)* Fix KICK S2S format and IRCOPS debug channel protection
- Use FMODE with service UID for InspIRCd channel mode enforcement
- *(chanserv)* Hide topic in INFO when channel has +s or +p mode
- *(inspircd)* Use service UID as FTOPIC source instead of server SID
- *(chanserv)* Show topic author in INFO command for InspIRCd
- *(migrations)* Use modifyColumn instead of changeColumn in Version20260328184511
- *(migrations)* Remove duplicate no_expire column from Version20260411035026
- *(chanserv)* Exempt IRCOP/ROOT from throttle and channel limit on REGISTER
- *(security)* Prevent IP exposure in CHGHOST when clearing vhost
- *(operserv)* Reject non-IRCops before showing syntax on oper-only commands
- *(antiflood)* Exempt IRCops from shared IP bucket so they are never blocked
- *(antiflood)* Exempt root admins from rate limiting, not just server IRCops
- *(antiflood)* Show human-readable IP in debug channel and exempt root admins
- Multiple critical IRC protocol bugs and 100% test coverage
- InspIRCd INVITE requires timestamp and re-enforce MLOCK/+r/topic on every channel sync
- Apply registered channel modes/MLOCK/topic/rank on IRCOPS_DEBUG_CHANNEL when ChanServ creates it but it was missing from IRCd burst
- Always apply stored topic when channel is new or was empty
- Track service-joined channels locally so INVITE and other commands use correct channel timestamp
- *(oper)* Update MOTD syntax translations
- *(chanserv)* Update channel lastUsed on ChannelSyncedEvent during burst
- *(test)* Update unsupported-language assertions for 14-language set
- *(nickserv)* Correct info.language padding misalignment across all 14 languages
- *(operserv)* Auto-create permissions from registry on ROLE PERMS ADD, add ALL/CLEAR subcommands
- *(i18n)* Align command syntax brackets with AGENTS.md rules across all 14 languages
- *(operserv)* Supply snomask parameter when setting +s mode on InspIRCd
- *(operserv)* Use +* as default snomask to avoid opertype permission errors
- *(nickserv)* Add missing SASET translation block to 13 languages
- *(inspircd)* Remove ircop-only user modes that require IRCd-side config
- *(protocol)* Resolve IRCd compatibility inconsistencies
- *(irc)* Preserve ChanServ rank on debug channel burst
- *(operserv)* Join MOTD debug bots without rank
- *(chanserv)* Require channel rank for registration
- *(nickserv)* Restore nick after pending guest rename
- *(nickserv)* Block commands for accounts in pending deletion state
- *(chanserv)* Deny auto-ranks for nicks in pending deletion state
- *(nickserv)* Invalidate identification session on DROP
- *(chanserv)* Deny desired rank for suspended and pending deletion nick accounts
- *(chanserv)* Strip ranks for non-identified users on secure channels
- *(security)* Close 5 auth bypass vectors in nick/channel protection
- Pending_deletion STATUS translations, format and alignment

### 💼 Other

- *(nickserv)* Add resend.throttled message for RESEND rate limit
- *(chanserv)* Move INVITE after LEVELS in help command list
- *(chanserv)* Move HALFOP/DEHALFOP before VOICE/DEVOICE in help command list
- *(chanserv)* Move INFO after REGISTER in help command list
- *(nickserv)* Place INFO after SET, STATUS after INFO in help command list

### 🚜 Refactor

- *(maintenance)* Rename env var to generic MAINTENANCE_INTERVAL
- Apply .cursorrules and add property hooks to RegisteredNick
- *(irc)* Separate protocol adapters from network state persistence
- *(domain)* Make Uid protocol-agnostic
- *(events)* Align subscriber priorities with Symfony 7.4 docs
- Remove non-documentation comments from source
- *(nickserv)* Extract methods in InfoCommand for clarity
- Decouple domain from Doctrine, split SetCommand, add NickProtectionService, remove repos from IRC adapters
- Decouple IRCd protocol from services core
- Decouple services from core via ports and Service Command Gateway
- *(nickserv)* Sync vhost for identified users on connect via dedicated service
- One protocol module per IRCd type, remove generic delegators
- *(irc)* Dispatch ChannelSyncedEvent before UserJoinedChannelEvent
- *(services)* Move SET handlers into command namespace
- *(irc)* Normalize adapter housekeeping changes
- Align codebase with .cursorrules (Core/Services, readonly, ports, entity methods)
- *(chanserv)* Batch channel rank MODE and strip only actual prefix letters
- Apply .cursorrules (memory, priorities, final/readonly, Yoda, SRP)
- Make IRCEventSubscriber final readonly
- Extract validateAddArgs, ensureCanAddAccess, performAddAccess in AccessCommand
- Add resolveMemberContext and applySecureStripOnJoin in ChanServChannelRankSubscriber
- Unify HELP design with UnifiedHelpFormatter and adapters
- Reorganize .env with grouped sections by service
- *(tests)* Remove AllowMockObjectsWithoutExpectations, use stubs and expects
- Annotate unreachable code with @codeCoverageIgnore
- Use PASSWORD_DEFAULT instead of fixed Argon2id algorithm
- Fix AGENTS.md violations and improve architecture
- Use PHP 8.4 property hooks for entity validation
- Split AGENTS.md into modular skills
- Remove all default permissions from OperServ roles
- Remove hardcoded roles - all roles stored in database only
- Rename AdminAccessHelper to IrcopAccessHelper
- Rename OperAdmin to OperIrcop throughout codebase
- Consolidate 13 fragmented migrations into single baseline schema
- *(chanserv)* Use translation keys for ACCESS LIST and AKICK LIST output
- Abstract +r and +P mode letters to protocol-specific configuration
- Unify string concatenation and introduce UserMask ValueObject
- Add typed constants for PHP 8.4+ compliance
- Replace signature colors with red hearts using unicode escape
- *(services)* Migrate ChanServ and MemoServ to voter-based authorization
- *(services)* Migrate OperServ to voter-based authorization
- *(security)* Empty permission lists until commands are implemented
- *(security)* Remove unused permission constants and update docs
- *(security)* Remove OperServ permission constants until commands are implemented
- Introduce NickForceService for unified guest nick forcing
- *(env)* Rename IRC_SERVICES_HOST to IRC_SERVICES_VHOST
- *(test)* Use #[Test] attribute instead of test prefix
- Unify FORBIDVHOST LIST format with ChanServ LIST commands
- Remove '(IRCop only)' suffix from permission translations
- *(translations)* Standardize terminology and placeholders
- *(nickserv)* Change history entry format to use # prefix
- *(security)* Extract permission constants to dedicated classes
- *(chanserv)* Replace kick-all with channel notice on suspension
- Reorder IRCop command display order in ChanServ and NickServ
- *(chanserv)* Simplify topic lock check in ChanServTopicSyncSubscriber
- Remove all references to Anope from source code and docs
- *(migrations)* Rewrite all migrations to use Doctrine Schema API for SQLite/MariaDB compatibility
- Auto-generate service UIDs on burst instead of hardcoding in .env
- Reorganize .agents/ skills and slim AGENTS.md (488→133 lines)
- *(i18n)* Replace nickname/nick/nicks with apodo/apodos in Spanish translations for terminological consistency
- Centralize relative expiry parsing
- Enforce max 3 returns, PHP 8.4 array functions, fix auth bypass bugs
- Enforce architecture boundaries

### 📚 Documentation

- Add README with installation and configuration guide
- Add CC BY-NC 4.0 license with attribution integrity
- Document PHP extensions and stack in README
- Set Unreal 6.2.2 and InspIRCd 4.9.0 in README
- Update architecture and running docs
- Add AGENTS.md for agentic coding guidelines
- Expand AGENTS.md with full rules, remove .cursorrules from .gitignore
- Sync README Architecture section with current codebase structure
- Update README architecture and MemoServ docs
- Document PHPUnit test suite
- Add .agents structure by type and remove testing section from README
- Update testing-coverage-priorities with current coverage and covered list
- Update testing-coverage Summary (795 tests, 1884 assertions, coverage %)
- Update testing Summary (823 tests, 1960 assertions)
- Require running php-cs-fixer before every commit
- Update testing summary to 878 tests, 2068 assertions
- Add CRITICAL RULE for test doubles and mocks in testing README
- Add Agent 5 division and commands to testing-coverage-priorities
- Use English only in markdown; add Division by Agents section
- Add mandatory 100% test coverage rule (NON-NEGOTIABLE)
- Use scripts/check-coverage.sh for coverage verification in AGENTS.md
- *(services)* Add IRCOP commands permission system documentation
- *(services)* Add commands.md skill for IRC service commands
- *(agents)* Update skills table with all available skill files
- *(agents)* Add parallel execution workflow to AGENTS.md and skill files
- *(agents)* Reorganize pre-commit verification order
- Simplify README.md for production use
- *(agents)* Add php -l syntax check as first verification step
- *(agents)* Add Golden Rules section for mandatory parallelization
- *(agents)* Update IRCop and ChanServ command docs for level_founder and forbidden channel rules
- *(agents)* Update documentation for level_founder audit and translation rules
- Add ChanServ HISTORY command documentation and env config
- Change license from CC-BY-NC-4.0 to AGPL-3.0-or-later and remove ChanServ HISTORY section from README
- Add test server links for trying the bots
- Rewrite README.md with full command reference and i18n docs, reorganize .env
- Add live MCP validation guidance

### ⚡ Performance

- O(1) findByNick and O(user channels) on QUIT

### 🎨 Styling

- *(nickserv)* Info symbol in help header; fix blank lines between sections
- *(nickserv)* Color commands green (\x0303) in all user-facing messages
- Apply PHP-CS-Fixer to codebase
- Add strict_types declaration to config reference
- Add type declarations to class constants
- Apply PHP CS Fixer to HelpCommand (Yoda, use function strlen)
- Apply php-cs-fixer to test files
- Apply php-cs-fixer formatting
- Improve php-cs-fixer rules for PHP 8.5

### 🧪 Testing

- Adjust PHPUnit coverage configuration
- Add unit tests for Domain layer
- Add unit tests for Application layer
- Add unit tests for Infrastructure layer
- Add unit tests for NickServ command handlers
- Add unit tests for ChanServ command handlers
- Add unit tests for MemoServ command handlers
- Add unit tests for remaining NickServ command handlers
- Add unit tests for remaining ChanServ command handlers
- Add unit tests for MemoServ command handlers
- Add UI ConnectCommand and ConnectToServerHandler tests
- Add protocol handler tests for Unreal and InspIRCd
- Add subscriber, voter, and integration tests to improve coverage
- Add coverage tests for complex subscribers and bots
- Add RegisteredNickDoctrineRepository tests for findRegisteredInactiveSince and deleteExpiredPending
- Add missing Infrastructure subscriber and bridge tests
- Add IRCClientTest for connection loop and lifecycle
- Add SymfonyAuthorizationCheckerAdapterTest, update coverage Summary
- Add Connection layer tests (ActiveConnectionHolder, SocketConnectionFactory, SocketConnection)
- Add IRCClientFactoryTest
- Simplify redundant tests (SymfonyAuthorizationCheckerAdapter, SocketConnectionFactory)
- Add ServiceBridge and SyncCompleteDispatcher tests
- Add ProtocolHandlerRegistry, ProtocolNetworkStateRouter, and extend adapter/gateway tests
- Extend ChanServAccessHelper coverage
- Add IdentifiedSessionRegistry, IdentifyFailedAttemptRegistry, PendingEmailChangeRegistry, BurstState tests
- Add TimezoneHelpProvider edges, NickServPermission, ChannelDropEvent, NickIdentifiedEvent
- ChanServAccessHelper canManageLevel returns false when level not strictly higher
- Extend ChannelAccess, IdentifyFailedAttemptRegistry, UnifiedHelpFormatter coverage
- RecoveryTokenRegistry consume missing nick, ChannelRegisterThrottleRegistry cooldown; docs: update test count
- ChanServService dispatch guards (operOnly, notIdentified, syntax), UnifiedHelpFormatter omit HELP in general list; docs: update test count
- NickServService and MemoServService dispatch guards (empty, operOnly, notIdentified, syntax); docs: update test count
- ChanServAccessHelper getDesiredPrefixLetter (a,h,v,empty), UnifiedHelpFormatter shouldShowCommandInGeneralHelp; docs: update test count
- EmailMasker mask empty local part; docs: update test count
- MlockStateFromChannelResolver skips disallowed letters, omits empty param, deduplicates; docs: update test count
- SecureToken hex(0) returns empty string; docs: update test count
- ChannelName equals false, VhostValidator max length boundary; docs: update test count
- Uid max length boundary, Nick equals false; docs: update test count
- ChannelMemberRole fromSjoinEntry no prefix, highestRoleFromLetters single and unknown; docs: update test count
- HelpCommand oneArg command help, general help with inactivity expiry; docs: update test count
- HelpCommand HELP cmd sub shows subcommand help; docs: update test count
- HelpCommand unknown sub falls back to command help; docs: update test count
- InviteCommand when sender null completes without sending invite; docs: update test count
- *(ChanServ)* Extend Domain ChanServ coverage with boundary and default cases
- *(Domain/IRC)* Complete coverage for Channel, ChannelMember, ChannelMemberRole, NetworkUser
- *(NickServ)* Extend Domain NickServ tests coverage
- *(Application/Helper)* Add edge-case tests for EmailMasker and SecureToken
- *(Application/Port)* Add ChannelView test for members, timestamp and modeParams
- *(MemoServ)* Add MemoServContext and HelpFormatterContextAdapter tests
- *(Application/Shared)* Extend UnifiedHelpFormatter coverage
- *(Infrastructure/Messenger)* Add ConsumerProcessManagerTest
- *(ChanServ)* Add tests for context, handlers, listener and maintenance
- *(IRC)* Add IRCClient maintenance cycle dispatch tests
- *(Mail)* Extend SendEmail, SendEmailHandler and add SymfonyMailerAdapter tests
- *(Maintenance)* Extend MaintenanceScheduler and RunMaintenanceCycleHandler tests
- *(MemoServ)* Extend domain entity and exception tests
- *(Infrastructure)* Add NickServ/MemoServ listener tests and fix DoctrineIdentityMapClear
- Add coverage for NickServ context, services, maintenance and IRC network
- Add coverage for classes below 100%
- Add AllowMockObjectsWithoutExpectations to fix PHPUnit 13 notices
- Add coverage for NickStatus, RunMaintenanceCycle, SocketConnection, MemoDoctrineRepository
- Improve coverage for AccessCommand, ChanServService, NickProtectionService, adapters and enricher
- Add NickServBot coverage (sendMessage, setUserAccount)
- *(Agent 4)* Extend IRC Core coverage for adapters and NetworkEventEnricher
- *(MemoServ)* Improve coverage for Agent 3 (HelpCommand, ListCommand, DelCommand, throttle, bot)
- Increase Application layer coverage from 68% to 80%
- Improve coverage from 85% to 95% and fix deprecations
- Fix PHPUnit notices (0 remaining)
- Add coverage for StatusCommand, SetEmailHandler, DeopCommand
- Improve coverage from 97.50% to 98.11% lines
- *(NickServBot)* Cover setUserVhost when not connected (writeToConnection false)
- Update phpunit config and test suites (ChanServ, NickServ)
- Improve test coverage to 99.06% lines (2157 tests, 5846 assertions)
- Improve coverage to 99.56% lines (2203 tests, 6474 assertions)
- Improve coverage to 99.61% lines (2207 tests, 6514 assertions)
- Achieve 100% code coverage
- Add OperServ command tests (HelpCommand, IrcopCommand, RoleCommand)
- *(OperServ)* Add complete test coverage for OperServ module
- Achieve 100% test coverage
- *(chanserv)* Complete 100% test coverage for AkickCommand
- *(chanserv)* Complete 100% test coverage for ChannelAkick entity
- *(chanserv)* Achieve 100% test coverage for AkickCommand
- Achieve 100% coverage for ChanServAkickEnforceSubscriber and AkickCommand
- Add tests for getSender() and getSenderAccount() in Context classes
- Complete coverage for IrcopContextInterface and permission branches
- Achieve 100% test coverage for services and command handlers
- Add coverage for non-auditable handler with permission check
- Add IRCop mode tests for SetVhostHandler
- Add test for option without value in debug notifier
- *(chanserv)* Add 100% coverage for SUSPEND/UNSUSPEND feature
- *(chanserv)* Add level_founder audit tests and usesLevelFounder verification
- *(inspircd)* Add tests for InspIRCdCapab and ChannelModeSupportFactory
- *(inspircd)* Update existing tests for dynamic channel mode support
- Update getOrder assertions for reordered ChanServ/NickServ commands
- *(infrastructure)* Add buildModeParams coverage for InspIRCd and UnrealIRCd UserModeSupport

### ⚙️ Miscellaneous Tasks

- Remove Controller directory and simplify routing config
- *(protocol)* Align PROTOCTL capabilities with Anope's set
- Add PHP-CS-Fixer and dev config
- Align generated reference config with Symfony output
- *(php-cs-fixer)* Remove redundant comments
- *(config)* Add NICKSERV_RESEND_MIN_INTERVAL and nickserv.resend_min_interval
- Apply php-cs-fixer config, reference and NickServ handler updates
- Add Symfony Messenger and doctrine transport config
- Unify IRC SID to IRC_SERVER_SID in .env
- Update composer.json (license, name, version constraints)
- Update config reference schema
- Remove unused src/Entity and src/Repository directories
- Exclude doctrine channel from app log to reduce noise
- *(nickserv)* Do not log NOTICE output to irc channel
- Extend NickServ repository and notifier, add mail translations
- Add ChanServ env variables to .env
- Update config reference
- Exclude config/reference.php from php-cs-fixer via notPath
- Add .vscode to gitignore
- *(test)* Add phpunit setup and test env config
- Update .gitignore — remove /.roo/, use /docs/
- Update dependencies (symfony 7.4.7, doctrine/dbal 4.4.3)
- Update dependencies (phpunit 13.0.6, symfony 7.4.8)
- Set APP_ENV to prod
- Ignore backups/ directory
- Change NICKSERV_GUEST_PREFIX to Ares-
- Change default language to English and update README accordingly
- *(opencode)* Add project MCP config
- Target PHP 8.5 runtime
- Configure code review graph

### ◀️ Revert

- Undo PHPUnit notices cleanup
