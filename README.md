# Josler for Moodle (local_josler)

This plugin connects a Moodle site to Josler, a platform for journal clubs in medical education.

After the connection is made, teachers add **Josler** to a course from the activity chooser and pick a journal club. Learners open the journal club from the course, and its completion comes back to the Moodle gradebook.

The plugin is a thin connector. It sets up one site-level LTI 1.3 external tool and keeps it registered in Josler. Every launch is done by Moodle's own **External tool** activity. The plugin adds nothing to course pages and has no database tables.

## What you need

- Moodle 4.5, 5.0, 5.1, 5.2 or 5.3.
- A **Josler organization account**. An administrator of your organization registers a *Partner API client* in Josler (Settings > Partner API Clients > Register client) with these choices:
  - type **Live** (not Sandbox; this cannot be changed after the client is created),
  - sign-in method **Client secret**,
  - scope **Connect an LMS (Moodle plugin)** (`lms.connect`); no other scope is needed.

  Josler shows the client ID and the client secret once, when the client is saved.
- The Moodle activity **External tool** must be enabled (it is enabled by default).
- The Moodle server must be able to reach `https://joslerapi.journalclub.net` over HTTPS (port 443).
- The Moodle site itself must use HTTPS.

## Installation

1. Download the ZIP file.
2. In Moodle, open *Site administration > Plugins > Install plugins*, upload the ZIP file and follow the steps.

Or unpack the ZIP file into the folder `local/josler` of your Moodle code (`public/local/josler` from Moodle 5.1 on) and open *Site administration > Notifications*.

The plugin needs no Composer packages and no other plugin.

## Set-up

1. Open *Site administration > Plugins > Local plugins > Josler > Josler settings*.
2. Leave the environment on **Production**. Enter the **client ID** and the **client secret** and save. The secret is stored encrypted and is not shown again.
3. Open *Site administration > Plugins > Local plugins > Josler > Josler connection*.
4. Press **Test connection**. The page shows the name of your Josler organization, or a clear error.
5. Press **Connect**. The plugin
   - creates the external tool "Josler" (LTI 1.3, Deep Linking, grade service, shown in the activity chooser, opens in a new window), and
   - sends the LTI values of your Moodle site to Josler.
6. In a course, a teacher turns editing on, adds the activity **Josler** and picks a journal club.

Later:

- **Connect again** sends the values again and puts the Josler settings of the tool back.
- **Disconnect** tells Josler to switch this Moodle site off. The external tool stays in Moodle, so course links are not lost. **Connect** switches the site on again.
- Once an hour a scheduled task checks the connection. The connection page shows the result. A failed check is written to the Moodle log (event "Josler connection failed").

The environment **Other (testing)** is only for an address that Josler support gave you. The address must start with `https://`.

## Who may do what

| Who | What |
|---|---|
| Site administrator | Changes the settings; tests, connects and disconnects. |
| Users with the capability `local/josler:manage` (managers by default) | Test, connect and disconnect. Without the right to change the site configuration, they find the page under *Site administration > Plugins > Josler connection*. |
| Teachers | Add Josler to a course with the normal rights of the External tool activity. |
| Learners | Open the activity. They cannot configure anything. |

## Data that is sent

**From the plugin to Josler** (only when an administrator tests, connects or disconnects, once an hour for the check, and on upgrade and uninstall):

- the client ID and the client secret, to get a short-lived access token;
- the name and the address of the Moodle site, the LTI client ID and the deployment ID of the tool, the three LTI addresses of the site, the Moodle version and the plugin version.

No user data is part of these calls. The client secret and the token are never written to a log.

**From Moodle's External tool activity to Josler**, when a user opens a Josler activity:

- the Moodle user ID, the username, the ID number, the first name, the last name and the email address of the user;
- the role of the user in the course;
- the ID, the ID number, the short name and the full name of the course, and the name of the activity.

**From Josler to Moodle:** a completion grade for the user, which Moodle stores in the gradebook.

The plugin itself stores no personal data. It implements Moodle's Privacy API and lists Josler as an external location in the privacy registry. See the privacy policy of Josler for how Josler handles the data.

## Uninstalling

Open *Site administration > Plugins > Plugins overview* and uninstall **Josler**. The plugin then

- tells Josler to switch this Moodle site off,
- removes its settings, its scheduled task and its capability, and
- removes the external tool "Josler" only when no activity uses it. When courses still use the tool, it stays, and you can remove it later under *Site administration > Plugins > Activity modules > External tool > Manage tools*.

## Troubleshooting

| Message | What to do |
|---|---|
| The client ID or the secret is wrong, or the client was revoked in Josler. | Check both values. Make a new client in Josler when the secret is lost. |
| This client may not connect an LMS. | Add the scope "Connect an LMS (Moodle plugin)" (`lms.connect`) to the client in Josler. |
| This is a sandbox client: nothing will be saved in Josler. | The client was registered as "Sandbox". Register a new client as "Live" and enter its client ID and secret. |
| This Moodle site is already connected to another Josler organization. | Disconnect it there first, or contact Josler support. |
| The address must be HTTPS and reachable from this server. | Check the address. Check *Site administration > General > Security > HTTP security*: the host must not be blocked and the port must be allowed. Check that the server trusts the certificate. |
| Josler did not answer. | Check that the Moodle server can reach the Josler API, then try again. |

## Supported versions

| | |
|---|---|
| Moodle | 4.5 to 5.3 |
| PHP | 8.1 to 8.4 (as the Moodle version allows) |
| Database | PostgreSQL, MySQL and MariaDB |

## Support

- Documentation and source code: <https://github.com/Josler-moodle/moodle-local_josler>
- Issue tracker: <https://github.com/Josler-moodle/moodle-local_josler/issues>

## Licence

Copyright 2026 MD Access, LLC

This program is free software: you can redistribute it and/or modify it under the terms of the GNU General Public License as published by the Free Software Foundation, either version 3 of the License, or (at your option) any later version.

This program is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public License for more details.

You should have received a copy of the GNU General Public License along with this program. If not, see <https://www.gnu.org/licenses/>.
