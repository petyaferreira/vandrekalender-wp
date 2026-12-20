"""Send the daily agent's report to kontakt@allevandreture.dk, from the same mailbox.

Run by .github/workflows/daily-agent-email.yml. Reads SMTP_HOST, SMTP_PASSWORD,
SUBJECT and BODY from the environment. Any failure exits non-zero, so the
workflow run goes red.
"""

import os
import smtplib
import ssl
import sys
from email.message import EmailMessage
from email.utils import formatdate, make_msgid

MAILBOX = "kontakt@allevandreture.dk"

missing = [name for name in ("SMTP_HOST", "SMTP_PASSWORD", "SUBJECT", "BODY") if not os.environ.get(name, "").strip()]
if missing:
    sys.exit(f"daily-agent-email: missing {', '.join(missing)} (docs/contributing/project-setup.md)")

message = EmailMessage()
message["From"] = f"Vandrekalender daily agent <{MAILBOX}>"
message["To"] = MAILBOX
# One line: a newline in a header is an error.
message["Subject"] = " ".join(os.environ["SUBJECT"].split())
message["Date"] = formatdate()
message["Message-ID"] = make_msgid(domain="allevandreture.dk")
message.set_content(os.environ["BODY"])

with smtplib.SMTP_SSL(os.environ["SMTP_HOST"], 465, timeout=30, context=ssl.create_default_context()) as smtp:
    smtp.login(MAILBOX, os.environ["SMTP_PASSWORD"])
    smtp.send_message(message)

print(f"Sent to {MAILBOX}: {message['Subject']}")
