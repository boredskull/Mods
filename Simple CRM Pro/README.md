# Salesforce Integration

Links an SMF 2.1 forum to Salesforce. Hooks only, no core file edits, ISC licence.

**In development.** This is version 0.9.0.

## What it does

- **Secure connection**: uses a Salesforce external client app, with the secret stored encrypted.
- **Members**: sends them as contacts or leads, links people who are in Salesforce already, and keeps their details up to date.
- **Field mapping**: choose which profile details go in which Salesforce fields, custom ones included.
- **Support cases**: turns topics into cases, by board or with a button, and adds replies as comments.
- **Leads**: turns forms made with Topic Forms into leads.
- **Updates back**: brings case statuses and public comments back to the topic.
- **Profiles and groups**: shows chosen Salesforce details on profiles, and gives out membergroups by account.
- **Sign in with Salesforce**: for your staff, or customers with an Experience Cloud login.
- **Member choice**: members see what is shared and can stop it.
- **Background queue**: sends everything from a scheduled task and tries again if Salesforce is busy.
- **Log and limits**: records what was sent and what went wrong, and stops before using up your allowance.
- **Its own permission**: let a trusted group manage it without making them full admins.

## Roadmap

- [x] **0.1.0** Package, admin pages, permission and server check
- [x] **0.2.0** Secure connection to Salesforce
- [x] **0.3.0** API client with token renewal, limits and a log
- [x] **0.4.0** Members to contacts or leads
- [x] **0.5.0** Field mapping
- [x] **0.6.0** Background queue and bulk sync
- [x] **0.7.0** Topics to cases, chosen replies, and leads from forms
- [x] **0.8.0** Case updates back to the forum, profile details and membergroups
- [x] **0.9.0** Sign in with Salesforce, member choice, and links with other BoredSkull mods
- [ ] **1.0.0** Dashboard and first full release

## Requirements

- SMF 2.1
- PHP 7.2 or later with cURL and OpenSSL
- An `https://` forum address
- A Salesforce edition with API access

## Installing

Zip the contents of this folder with `package-info.xml` at the top level, upload it in SMF's Package Manager and install. The pages are under **Admin > Salesforce > Salesforce Integration**, and the Connection page has the steps for Salesforce.

## Hooks for other mods

- `integrate_bssf_sources(&$sources)` adds details that can be mapped to Salesforce fields.
- `integrate_bssf_source_values(&$values, $wanted)` fills them in, by member and key, as plain text.
- `integrate_bssf_case_status($topic, $status, $closed, $old)` runs when a case changes status.

This is an independent mod. It isn't made or endorsed by Salesforce.
