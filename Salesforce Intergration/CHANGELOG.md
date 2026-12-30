# Changelog

## 0.3.0

- Added the API client. It signs in again by itself when a token runs out.
- Added limits on daily calls, and on how much of the org's allowance can be used.
- Added a log of connections, errors and pauses, kept for 30 days.

## 0.2.0

- Added a Connection page, using a Salesforce external client app and the client credentials flow.
- Added a connection test that shows the org's name and whether it's live, a sandbox or a Developer Edition org.
- The consumer secret and access token are stored encrypted.
- Only addresses on my.salesforce.com are accepted, so the details can't be sent anywhere else.

## 0.1.0

- Added the package, with a clean install and uninstall.
- Added a Salesforce section to the admin area, with Overview and Settings pages.
- Added a server check for cURL, OpenSSL and a secure forum address.
- Added the "Manage Salesforce Integration" permission, which only a full admin can give out.
- Added the mod to the credits page.
