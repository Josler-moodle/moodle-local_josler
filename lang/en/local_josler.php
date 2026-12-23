<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * English texts of the Josler plugin.
 *
 * @package    local_josler
 * @copyright  2026 MD Access, LLC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['apiurl'] = 'API address';
$string['apiurldesc'] = 'The address of the Josler API. It is used only with the environment "Other (testing)" and must start with https://.';
$string['clientid'] = 'Client ID';
$string['clientiddesc'] = 'The ID of the Partner API client that an administrator of your organization registered in Josler (Settings > Partner API Clients). It starts with "jc_". Register the client as "Live", with the sign-in method "Client secret" and the scope "Connect an LMS (Moodle plugin)".';
$string['clientsecret'] = 'Client secret';
$string['clientsecretdesc'] = 'The secret of the Partner API client. Moodle stores it encrypted and does not show it again.';
$string['connect'] = 'Connect';
$string['connectagain'] = 'Connect again';
$string['connected'] = 'Connected';
$string['connectedfailing'] = 'Connected, but the last check failed';
$string['connection'] = 'Josler connection';
$string['connectionintro'] = 'Connect this Moodle site to your Josler organization. Teachers can then add Josler journal clubs to their courses from the activity chooser, and completion is reported to the gradebook.';
$string['connectsuccess'] = 'This site is connected to the Josler organization "{$a}". Teachers can now add Josler from the activity chooser.';
$string['disconnect'] = 'Disconnect';
$string['disconnectlocal'] = 'This site is disconnected in Moodle. Josler could not be told, because the client is not valid any more. The external tool was kept.';
$string['disconnectsuccess'] = 'This site is disconnected from Josler. The external tool was kept, so course links are not lost.';
$string['environment'] = 'Environment';
$string['environmentdesc'] = 'Use "Production" unless Josler support gave you another address for testing.';
$string['environmentother'] = 'Other (testing)';
$string['environmentproduction'] = 'Production';
$string['erroraddressrefused'] = 'The address must be HTTPS and reachable from this server.';
$string['errorconflict'] = 'This Moodle site is already connected to another Josler organization.';
$string['errorinvalidclient'] = 'The client ID or the secret is wrong, or the client was revoked in Josler.';
$string['errorinvalidrequest'] = 'Josler did not accept the request. {$a->detail}';
$string['errornotconfigured'] = 'Enter the client ID and the client secret in the Josler settings first. With the environment "Other (testing)", enter the API address too.';
$string['errornotfound'] = 'Josler does not know this Moodle site. Connect again to register it.';
$string['errorplatforminactive'] = 'This Moodle site is switched off in Josler. Connect again to switch it on.';
$string['errorratelimit'] = 'Too many requests. Try again in a minute.';
$string['errorsandbox'] = 'Nothing was saved in Josler, because this is a sandbox client. Register a "Live" client in Josler and enter its client ID and secret here.';
$string['errorscopemissing'] = 'This client may not connect an LMS. Add the scope "Connect an LMS (Moodle plugin)" to the client in Josler.';
$string['errortimeout'] = 'Josler did not answer. Check the address and try again.';
$string['errortoolmissing'] = 'The external tool "Josler" was not found in Moodle. Connect again to create it.';
$string['errortoolsetup'] = 'Moodle could not prepare its LTI 1.3 key. Check the OpenSSL configuration of this server.';
$string['errorunavailable'] = 'Josler is not available at the moment.';
$string['errorunexpected'] = 'Josler gave an answer that this plugin does not understand.';
$string['eventconnectionestablished'] = 'Josler connection established';
$string['eventconnectionfailed'] = 'Josler connection failed';
$string['externaltool'] = 'External tool';
$string['josler:manage'] = 'Manage the Josler connection';
$string['lastcheck'] = 'Last check';
$string['ltidisabled'] = 'The activity "External tool" is disabled on this site. Enable it so that teachers can add Josler to their courses.';
$string['notconfigured'] = 'Not configured';
$string['notconnected'] = 'Not connected';
$string['organization'] = 'Organization';
$string['pluginname'] = 'Josler';
$string['privacy:metadata:josler'] = 'To open a Josler journal club from a course, the External tool activity of Moodle sends information about the user and the course to Josler. Josler sends a completion grade back. The Josler plugin itself stores no personal data in Moodle.';
$string['privacy:metadata:josler:course'] = 'The ID, the ID number, the short name and the full name of the course from which the user opens Josler.';
$string['privacy:metadata:josler:email'] = 'The email address of the user.';
$string['privacy:metadata:josler:fullname'] = 'The first name, the last name and the full name of the user.';
$string['privacy:metadata:josler:grade'] = 'The completion grade that Josler sends back for the user. Moodle stores it in the gradebook.';
$string['privacy:metadata:josler:idnumber'] = 'The ID number of the user.';
$string['privacy:metadata:josler:role'] = 'The role of the user in the course, for example teacher or learner.';
$string['privacy:metadata:josler:userid'] = 'The Moodle ID of the user.';
$string['privacy:metadata:josler:username'] = 'The username of the user.';
$string['sandboxnote'] = 'This is a sandbox client: nothing will be saved in Josler. Register a "Live" client in Josler for the real connection.';
$string['settings'] = 'Josler settings';
$string['state'] = 'State';
$string['statusdisconnected'] = 'Disconnected.';
$string['statusok'] = 'The connection works.';
$string['taskcheckconnection'] = 'Check the Josler connection';
$string['tasknotconnected'] = 'This site is not connected to Josler. There is nothing to check.';
$string['taskresult'] = 'Result of the Josler connection check: {$a}';
$string['testconnection'] = 'Test connection';
$string['testsuccess'] = 'The connection works. Josler organization: {$a}.';
$string['toolactivities'] = 'Activities that use the tool';
$string['toolclientid'] = 'LTI client ID';
$string['tooldeploymentid'] = 'LTI deployment ID';
