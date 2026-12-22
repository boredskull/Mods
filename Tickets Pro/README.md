# Tickets Pro 1.2.0
BoredSkull for Simple Machines Forum 2.1. PHP 7.3 or later. MySQL, MariaDB or PostgreSQL. ISC licence.

A private support desk for your forum. Members open tickets, your staff answer them, and nobody else can read them.

This mod was called SMF Tickets up to 1.1.0. Install Tickets Pro over 1.0.0 or 1.1.0: tickets, departments and settings are kept.

## Getting started
Install the ZIP through Package Manager. It opens Admin > Configuration > Tickets Pro. Open the Modification Support department, choose its staff membergroups and save. Administrators can always see every department.

## Members
Tickets > Open a ticket. Choose a department (if there is more than one), then a category and any custom fields. Members see only their own tickets. They get an alert, and an email if they want one, when staff reply, close a ticket or open one for them. They can mark a ticket as resolved and, if the admin allows it, reopen a closed one by replying. The Tickets button shows how many tickets have a new reply.

## Staff
- **Queues**: open, unassigned, assigned to me, waiting for staff and closed, with the number of tickets on each tab. Search by subject, member or #number, filter by department, and sort by date or priority.
- **On a ticket**: reply, write a staff note, insert a saved reply, assign it, change its priority, category or status, or move it to another department. Every change is recorded for staff to see.
- **From the list**: close, assign or change the priority of several tickets at once.
- **For a member**: open a ticket for somebody who contacted you another way.
- **Overview**: what is open, how long people are waiting, and the average time to a first reply over 30 days.

A staff reply moves the ticket to Waiting for member, and a member reply moves it back. New tickets alert the whole department. Member replies alert the person assigned, or the whole department if nobody is.

## Admin
- Close tickets automatically when the member has not answered for a number of days.
- Limit how many open tickets each member can have.
- Let members reopen closed tickets.
- Departments: description, staff groups, who can open tickets, up to 20 categories, up to 20 custom fields and up to 30 saved replies.
- Administrators can delete a ticket for good. Departments can be deleted once they have no tickets.

## Optional BoredSkull integrations
| Hook | What it does |
| --- | --- |
| integrate_boarddownloads_related | Adds Request support to Board Downloads pages and fills in the Modification field. |
| integrate_skullportal_blocks | Adds a My support tickets block. |
| integrate_ci_providers | Gives Community Insights the number of tickets opened. |

Tickets and staff notes are never sent to activity feeds or digests.

## For developers
From 1.2.0 SMFTickets.php holds only the hooks. SMFTickets-Core.php has the data functions, SMFTickets-Pages.php the ticket pages and SMFTickets-Admin.php the settings.

## Uninstalling
Tickets are kept unless you tick "Remove all data".

## Changes in 1.2.0
- Renamed from SMF Tickets to Tickets Pro.
- Added: moving tickets between departments, changing several at once, opening a ticket for a member, a record of changes, the overview, preview, SMF's own editor, sorting and department filter, department descriptions, limits on who can open tickets and how many, deleting tickets, and alerts when a ticket is closed.
- Fixed: what you had typed was lost if the ticket changed, the session timed out, something was missing or you replied too quickly.
- Fixed: emoji showed as codes on MySQL, and many of them could cut a subject short or give a database error.
- Fixed: messages close to the length limit were refused if they had line breaks.
- Fixed: search found nothing if you typed an apostrophe, a quote or &, and needed matching capitals on PostgreSQL.
- Fixed: /me showed the name of the person reading instead of the person who wrote it.
- Fixed: members were not told when staff or the automatic closing closed their ticket.
- Fixed: replies alerted only the person assigned, even after they had left the staff and could not open the ticket.
- Fixed: tickets stayed assigned to members who had been deleted.
- Fixed: emails used the sender's language instead of the reader's.
- Faster: 7 KB of code on every page instead of 28 KB, no department lookups on ordinary pages, and staff pages no longer read the whole member table.
