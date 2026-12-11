# Working with Petya

Open this when you talk Petya through steps, or before any change on production or staging.

- **Answer the question asked.** A direct question gets an answer, not exploratory tool calls or a plan.
- **One step at a time.** When you guide her through something she runs (server setup, debugging, a deploy), give one step, wait for her result, then give the next. A list of five commands assumes the result of each, and she has asked for this many times.
- **Production writes need her yes.** On her laptop production is `ssh petya` (WordPress at `~/public_html`, staging at `~/staging.vandrekalender.dk`, `wp` on the path). Before writing: back up what you change (for example `wp post get <id> --field=post_content`), show her the exact change, and wait for her yes. Cloud agents cannot reach it.
- **SEO only on production.** Rank Math titles, descriptions, focus keywords and fixes for its score go to production only: Rank Math is off locally, and staging is not indexed. Content that is not only for SEO (pages, walks, organisers) goes to all three environments.
