# Changes

## 1.0.0 (2026122300)

First release.

- Settings for the Josler environment, the Partner API client ID and the client secret (stored encrypted).
- Connection page with **Test connection**, **Connect** and **Disconnect**.
- **Connect** sets up the site-level LTI 1.3 external tool "Josler" (Deep Linking, grade service, activity chooser) and registers the Moodle site in Josler.
- Hourly check of the connection, with a log event when it fails.
- Privacy API: describes the data that goes to Josler and the grade that comes back.
- Supports Moodle 4.5 to 5.3, on PostgreSQL and on MySQL / MariaDB.
