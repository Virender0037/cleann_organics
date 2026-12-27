# NimbusPost settings

Settings → NimbusPost. Until values are saved **and switched on** there, the shop uses `NIMBUSPOST_*` from `.env`, as before.

1. NimbusPost → Settings → API keys: create a key.
2. Enter key and secret. Your password is asked again. They are stored encrypted and never shown again.
3. **Test connection** loads your warehouses. Choose one and enter its pickup pincode.
4. Try **Serviceability** with a customer pincode. It only asks; it books nothing.
5. Switch on. Then follow the first real booking in [production-readiness.md](production-readiness.md).

- Testing never books, schedules a pickup or uses wallet balance.
- If NimbusPost limits the key to IP addresses, add the server's address.
- Switching off stops new bookings. Existing parcels are still tracked.
- What customers pay for shipping comes from your zones and rates, never from NimbusPost's price.
- **Set the flat shipping charge** (Settings → Homepage & offers). Until it is saved, ₹60 below ₹499 applies and the admin bell reminds you.
