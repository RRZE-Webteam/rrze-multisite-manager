# Shortcodes and blocks

## Purpose

The page determines which shortcodes and blocks occur in a site's content. In addition to each entry, the output can include information about registration, provider, and occurrences.

## Access

Super admins access the network-wide page in Multisite Manager. Local administrators have a restricted page under **Tools > Shortcodes and blocks** when the website has a planned or saved analysis and they meet the requirements. Editors see the same page read-only while the network setting **Editor access to the analyses of their website** is on (default), including the request notice; see [Storage analysis – Access for editors](storage-analysis.md#access-for-editors). The setting **Show analysis request notice on the websites** can additionally expose the page for websites without an analysis and shows the address from **Email address for analysis requests** (default: network administrator email); the notice starts nothing. It is disabled by default.

## Usage

Tabs separate shortcodes and blocks. An analysis can be requested for an individual site. The status indicates whether a result exists, whether a next run is scheduled, and which execution mode is used.

## Scheduling and scale

Tasks are managed under **Monitoring > Shortcodes and blocks**. Small sites can be assigned to collective batches; larger sites receive their own scheduled task. The analysis is resumable, time-bounded, and stores only result data, not fully rendered content. Its runtime limit counts active PHP processing across slices, not time spent waiting for the external Cron service. Each completed slice persists a checkpoint before handing off to its continuation. If an individual task loses its continuation, the scheduler restores it from that checkpoint. If a collective-batch task loses its continuation, or makes no progress for two hours, it is ended, its checkpoint is deleted, and it starts again from the beginning with the next regular collective batch.

For an aborted or failed website in a collective batch, its monitoring row offers **Restart as individual task**. This removes only that website from the collective batch, clears its interrupted state, and schedules an individual task immediately. The remaining collective batch is not restarted or otherwise changed.

When a site that was removed from the analysis is explicitly added again, the scheduler immediately creates its next recurring appointment and resets the monitoring status. If the site joins a collective batch whose regular appointment is still days away, the scheduler additionally creates a prompt one-off batch pass without shifting the regular cycle. Start, phase, runtime, and end values from the earlier run are not shown as the state of the new assignment. Removing an analysis marks all of its central content generations obsolete immediately; their shortcode/block rows are removed later in bounded maintenance batches.

## Implementation and persistence

`Dashboard::renderShortcodeBlockAnalysisPage()` uses `ShortcodeBlockAnalysisSchedulerService` and `templates/shortcode-block-analysis-page.php`. `AnalysisStore` and `ContentAnalysisStore` persist results centrally in `rrze_msm_analysis_shortcodes` and `rrze_msm_analysis_blocks`, using the installation base prefix. Intermediate findings and phase checkpoints are separated into these same two tables. The common run record contains only orchestration data and, after publication, a compact summary. The per-site option `rrze_msm_shortcode_block_analysis_status` remains for scheduler status.

The result page states this scope in the notice **Scope of the analysis** above the counters. The content scanner records potential shortcode names from opening, self-closing and closing tags in the content (`post_content`) of posts and pages, independently of whether a shortcode is registered in the analysing request. Escaped literals such as `[[example]]` are skipped. Text in square brackets that is not a shortcode (for example `[PDF]`) can therefore appear in the results. The **Plugin** column is currently hidden (`Config::SHOW_SHORTCODE_PROVIDER_COLUMN = false`) because the list only contains WordPress Core shortcodes and cannot be edited yet. When enabled, it is taken from the fixed list `Config::KNOWN_SHORTCODES` (shortcode name → plugin name and plugin file); names that are not in this list are shown as “Unknown”. For an installed plugin the name links to its detail page (super admins only). Blocks are counted from parsed content and enriched from the runtime registry.

The scheduler keeps its existing individual/collective hooks and per-site locks. A collective invocation processes one website with at most ten content sub-batches and a 20-second budget; an individual task permits twenty sub-batches and 60 seconds. Continuations are scheduled after five seconds, subject to external Cron cadence. Only `post_content` of the post types `post` and `page` is analysed; post metadata and other post types are not read.

Individual input values above the configured input size (default 256 KiB) are not loaded or parsed. Each finding is limited to 8 KiB, the pending buffer to 256 KiB, and cumulative stored finding payloads to 4 MiB per phase. Limits are enforced during collection; no repeated serialization of the entire result is needed. Omitted or shortened details are marked as incomplete in the UI.

A shortcode finding is one occurrence. A block finding is one block type in one post with its number of occurrences (`occurrences`); nested blocks are counted, but paragraphs or headings of a post are not stored individually. Results created before 1.3.36-5 contain one finding per block occurrence and are shown with the same per-post counts until the next run.

The result limit (**Settings > Monitoring > Shortcode and block analysis**, `monitoring_shortcode_block_result_entry_limit`, default 1,000, range 100–5,000) is cumulative per website and applies separately to shortcodes and blocks. When it is reached, the first post whose findings can no longer be stored is recorded once as a data-limit event, and every further finding is only counted (`<kind>_limit_omitted` in the result summary). The page shows: the limit, the first affected post and the number of findings that were not stored. Other data-limit events (oversized input values, shortened fields, size budget) are listed at most once per reason, post and field; at most ten events are listed.

The detail page filters and sorts in the database and shows up to 50 findings per page. Locations are grouped within that page; a block or shortcode may therefore appear on several pages. Summary counts cover the entire completed generation. Monitoring does not load the findings.

A failed new run keeps the last successful result. [Runtime state and scheduler](runtime-state.md#central-analysis-tables) documents the schema and cleanup lifecycle.
