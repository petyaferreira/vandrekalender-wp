# 0030: The daily agent reports by email, sent by a GitHub workflow

Decided 20 December 2026 with Petya ([#416](https://github.com/petyaferreira/vandrekalender-wp/issues/416)).

## Decision

At the end of every run the [daily agent](../contributing/daily-agent.md) runs `./gh-rest.sh report`, which starts `.github/workflows/daily-agent-email.yml`. The workflow emails the report to `kontakt@allevandreture.dk`, over SMTP from that same mailbox. The agent does not send Claude push notifications.

## Why

- Petya has Claude notifications turned off. On 17, 18 and 19 December 2026 the agent stopped three times on the same issue and only said so in a push notification and the run log, so she did not know why no PR came.
- The agent comments on GitHub as her own account, and GitHub does not normally email people about their own comments.
- The mailbox password is a repository secret. The agent can start the email but never sees the password.
- When sending fails, the workflow run is red, and the report is still in the run log.

## Do not propose

- The Gmail connector on the routine: it gives an agent that runs unattended, and reads text from outside, access to Petya's whole mailbox.
- Sending through `wp_mail()` on production: it needs the production SSH key.

## Revisit when

The emails are not read, or Claude routines can send their report by email themselves.
