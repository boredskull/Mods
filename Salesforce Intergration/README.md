# Salesforce Integration

Links an SMF 2.1 forum to Salesforce. Hooks only, no core file edits, ISC licence.

**In development.** Version 0.1.0 is the groundwork and doesn't connect to Salesforce yet.

## Roadmap

- [x] **0.1.0** Package, admin pages, permission and server check
- [ ] **0.2.0** Secure connection to Salesforce, sandbox or live
- [ ] **0.3.0** API client with token renewal, usage limits and a log
- [ ] **0.4.0** Members to Contacts or Leads
- [ ] **0.5.0** Field mapping
- [ ] **0.6.0** Background queue and bulk sync
- [ ] **0.7.0** Topics to Cases
- [ ] **0.8.0** Updates from Salesforce to the forum
- [ ] **0.9.0** Links with other BoredSkull mods, member consent and data deletion
- [ ] **1.0.0** Dashboard and first full release

## Requirements

- SMF 2.1
- PHP 7.0 or later with cURL and OpenSSL
- An `https://` forum address

## Installing

Zip the contents of this folder with `package-info.xml` at the top level, upload it in SMF's Package Manager and install. The pages are under **Admin > Salesforce > Salesforce Integration**.

This is an independent mod. It isn't made or endorsed by Salesforce.
