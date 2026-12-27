# Email (SMTP) settings

Settings → Email. Until values are saved **and switched on** there, the shop uses `MAIL_*` from `.env`, as before.

1. hPanel → Emails: use a mailbox on your domain.
2. Fill in: server `smtp.hostinger.com`, port `465 (SSL)`, the full mailbox address as user name, its password, and the same address as sender. Your password is asked again.
3. **Test connection.** It signs in and disconnects; it sends nothing.
4. **Send a test** to your own address. Check that it arrives, also look in spam.
5. Switch on.
6. Request a password reset for a customer account of your own and check that it arrives.

- The password is stored encrypted with `APP_KEY` and never shown again. If `APP_KEY` changes, enter it again.
- Only ports 465 and 587, always encrypted. Servers on private or local addresses are refused, and the address that was checked is the one that is used.
- SPF, DKIM and DMARC are set in hPanel. Without them, mail may land in spam.
