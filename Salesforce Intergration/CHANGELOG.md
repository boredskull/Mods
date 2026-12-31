# Changelog

## 1.0.0 RC1

- Added a dashboard to the Overview page, with warnings about anything that needs a look.
- Runs with nothing to send now use one query for the queue instead of one for each kind of item.
- First release candidate for the full release.

## 0.9.0

- Added signing in with Salesforce, for existing and new members.
- Added a page in each member's profile showing what's shared, with a way to stop it.
- Added deleting a member's record from Salesforce when they leave or say no.
- Added cases from Tickets Pro, opportunities from Skull Store, clubs for field mapping, and two Automation Rules triggers.
- Added hooks for other mods.

## 0.8.0

- Case statuses come back to the forum, and can lock the topic or post a reply.
- Public case comments can be posted as replies.
- Added Salesforce details on member profiles, with their own permission.
- Added membergroups given out by Salesforce account.

## 0.7.0

- Added cases from topics, by board or with a button on the topic.
- Added replies as case comments: all of them, or only the ones staff pick.
- Added leads from forms, using Topic Forms, with each answer mapped to a lead field.
- Added the "Send topics to Salesforce" permission.

## 0.6.0

- Added a queue and a scheduled task, so nobody waits for Salesforce.
- New members and changed profiles are sent by themselves.
- Added "Queue everyone", which replaces sending 100 at a time.
- Items that fail are tried again for about a day. The Queue page shows what was given up on and why.

## 0.5.0

- Added field mapping for contacts and leads, with the fields read from your own org.
- Custom profile fields and fixed text can be mapped too.
- Dates, numbers, tick boxes and text lengths are made to fit the field.

## 0.4.0

- Added sending members to Salesforce as contacts or leads, 100 at a time or one by one.
- Members who are in Salesforce already are matched by email address and linked, not duplicated.
- Records that were already there aren't changed unless you ask for it.
- Added a Members page that shows who is linked and why anyone was refused.
- Moving to a different org forgets the old links.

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
