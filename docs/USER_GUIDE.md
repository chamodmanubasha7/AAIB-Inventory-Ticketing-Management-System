# User guide

The menu shows only what your role may use. Your name at the top right opens your profile, where you change
your phone number, picture and password.

**Bell.** Shows how many notifications you have not read, and the latest ones. Click one to open its record. *Notifications* lists all: search
them, mark them as read or unread, or move them to the archive. *E-mail preferences* decides which ones also come by e-mail.

**Dashboard.** Shows what matters for your role. With access to several modules, tabs lead to the dashboards of inventory, tickets and
maintenance, and to *Analytics*. Choose a period, and a branch if you may see all of them. Click a number to open the list behind it.

**Search.** The box at the top finds assets, tickets, maintenance, work orders, requests, transfers, stock, employees, branches, departments and
suppliers by number or name. It shows only records you may open.

## Roles

These are the starting permissions. A Super Admin can change them under **Roles**.

| Role | Main tasks |
|---|---|
| Super Admin | Everything, including settings, roles and administrator accounts |
| Admin | Employees, branches, assets, stock, approvals, ticket assignment, maintenance, all reports, audit log |
| Inventory Officer | Assets, stock, purchases, requests, issuing, returns, transfers, spare parts for maintenance; reads tickets and maintenance |
| Branch Manager | Sees the own branch, approves equipment requests, checks outgoing and confirms incoming transfers, assigns tickets, approves maintenance requests and verifies finished maintenance of the branch, branch reports |
| Staff | Requests equipment and maintenance, returns equipment, creates tickets |
| Technician | Works on assigned tickets and maintenance |
| Auditor | Reads everything including the audit log; changes nothing except the own profile |

## Everyone

**Sign in** with your work e-mail and the password you were given. At the first sign-in you choose your own password. After several wrong attempts
you must wait a few minutes. *Remember me* is only for a computer that nobody else uses. Sign out when you leave a shared computer.

**Request equipment.** *Available Equipment* → choose an item → *Request*. Or *Equipment Requests* → *Request
equipment*: choose equipment that is returned later, or supplies such as paper with a quantity. You are notified of the
decision. You can cancel the request until the equipment is issued.

**Return equipment.** *Asset Allocation* → open your equipment → request the return with a reason. It stays on your name
until the inventory officer has inspected it.

**Report a problem.** *New ticket*. Describe what happened and since when, choose the equipment if there is one,
and add a picture. You can change the ticket until someone starts to review it. Follow the progress and answer questions in the
comments. *Ticket Dashboard* counts your tickets.

**After the solution.** Rate the support and close the ticket, or reopen it with a reason if the problem is still there.

**Ask for maintenance** of equipment you hold: *Maintenance Requests* → *New request*. You are told when it is approved or rejected,
planned and finished. If you do not know what is wrong, create a ticket instead.

**Forgot your password?** Use the link on the sign-in page. It is valid for 60 minutes and works once.
If no e-mail arrives, ask an administrator for a temporary password.

## Inventory Officer

**See the overview.** *Inventory Dashboard* shows totals, charts, latest movements, low stock and warranties that end soon.
The dates apply to movements and allocations.

**Find something.** Lists change while you type or choose a filter. *Clear filters* shows everything again.
*Excel* and *PDF* on the asset list export what the filters show.

**Register an asset.** *Asset Management* → *Add asset*. The asset ID is created when you save.

**See what happened to an asset.** Open the asset, or *Asset History* for all assets. Click a number such as
`ALC-2026-00001` to open that record. The history cannot be changed.

**Issue equipment.** Open the approved request, choose the asset if only a category was requested, and issue it.
Without a request: *Asset Allocation* → *Issue equipment*. An employee always signs; you can add the department that uses it.
Supplies are taken from stock at that moment and are not returned.

**Accept a return.** *Asset Returns* → inspect → record the condition and the new status. Describe any damage.
Choose further inspection if you cannot decide yet; the item stays unavailable.

**Transfer to another branch.** *Branch Transfers* → choose an asset or a stock quantity, and the branch.

1. *Requested*: nothing has moved yet.
2. *Under review*: the sending branch checks that the items can be sent.
3. *Approved*: decided by someone with the permission to approve transfers (Admin at the start).
4. *Dispatched*: a stock quantity leaves the sending branch.
5. *Received*: the receiving branch has confirmed the arrival and now holds the items.

The managers of both branches are told about each step.

A transfer can be rejected with a reason, or cancelled by the requester before it is dispatched.

**Receive goods with a purchase.** *Purchases & Deliveries* → create the purchase → when goods arrive, open it and enter the
received quantities. Partial deliveries are possible. Stock increases automatically.

**Stock without a purchase.** *Stock Management* → *Stock in*, *Stock out* or *Adjust*. Every change needs a reason. An
adjustment changes the stock only after someone else has approved it.

**See what is running out.** *Low Stock Items* lists the shortage in each branch, with a link to *Stock in*.

**Spare parts.** Open the maintenance job while the work is running → *Spare parts* → *Take from stock*. The stock goes down at
once. *Return* puts an unused part back. *Spare Parts Usage* lists all parts.

## Branch Manager

**Decide on requests.** *Equipment Requests* → open → *Approve* or *Reject*. A rejection needs a reason.
You cannot decide on your own request.

**Transfers.** *Branch Transfers* → open the transfer. If the items leave your branch, choose *Confirm review* after checking that they can be sent.
If they come to your branch, choose *Confirm arrival* only when they have really arrived.

**Handle tickets** of your branch as described for the Admin. Targets, workflow and categories are set by an Admin.

**Maintenance.** *Maintenance Requests* → *To be decided*: approve or reject. *Maintenance Records* → *Completion reports*: check the
report of the technician, then approve it or return it with a note. You can also approve work orders. Dates and technicians are
set by an Admin.

## Admin

**Add an employee.** *User Management* → *Add employee* with a temporary password. The employee must change it at the
first sign-in. Deactivating an account ends its session at once.

**Handle tickets.** *Ticket Management* → tab *Unassigned* → open the ticket.

1. *Start review* if you need time to check it, or *Reject* with a reason.
2. *Assign technician*: the list shows how many open tickets each one has. Add a due date and instructions if needed. The
   requester does not see the instructions.
3. *Priority and due date* can be changed later. Give a reason; the requester and the technician are told.
4. When the ticket is resolved, the requester or you can close it.

*Technician Workload* compares the technicians. *Ticket History* shows every step of all tickets. *Ticket Feedback* lists the
ratings; you can withdraw one that was a mistake, and the requester can then rate again.

**Set the ticket rules.** *SLA & Workflow* → *Targets and rules*: hours for the first response and for the resolution of each
priority. Leave them empty if AAIB has no rule; tickets then only show their age. Choose whether only working hours count, and
enter holidays. *Status workflow*: which status can follow which, and who may change it.

**Handle maintenance.**

1. *Maintenance Requests*: approve a request, or create a job yourself with *New maintenance*.
2. On the page of the job: *Plan and assign* the date and the technician. The list shows how busy each one is.
3. If needed, add a checklist and *Write a work order*. The work starts only after the work order is approved.
4. The technician sends a report. *Approve* it, and the job is completed and the asset is updated; or *Return for correction*.
   You cannot approve a report you sent yourself.
5. Mistakes in an approved report: *Correct this report*. The earlier version stays in the history.

**Repeat maintenance.** *Schedules* → *Add schedule*: asset, how often, first date, technician and checklist. The system creates
the work a few days before. *Calendar* shows jobs and coming dates; click a day to create a job.

**Checklists and rules.** *Checklist Templates*: the computer and vehicle lists are only examples, not an official standard. Change
them or add your own. *Maintenance Settings*: reminder days, currency, and what happens when an inspection fails.

**Cost.** *Maintenance Expenses* and the cost reports by job, asset, branch and month.

**Announcements.** *Announcements* → title, text, and all employees, one branch or one role.

**Approvals.** The dashboard shows stock, transfers and requests that wait for a decision.

## Technician

1. Open the ticket (*Ticket Management* → *Assigned to me*). *Accept assignment* confirms it, *Start work* begins it.
2. Write comments and add pictures. *Internal note* hides a comment and its files from the requester. If you must wait, choose
   *Put on hold*: for information, parts, approval or something else.
3. For a repair choose *Open maintenance*, or open the job under *Maintenance Records*. *Accept assignment*, then *Start work*.
4. On the page of the job: save progress and pictures, take parts from stock, record expenses with the invoice, and fill in the
   checklist. *Finish inspection* closes it. If something failed, create a follow-up request or ticket.
5. *Send report* with the work, the result and the condition of the asset. Somebody else verifies it; if it comes back, correct it
   and send it again.
6. In the ticket choose *Mark resolved* and describe the solution.

## Ticket status

```
Submitted → Under review → Assigned → In progress → Resolved → Closed
                                          ↕              ↓        ↓
                                       Pending         Reopened ←─┘
```

A ticket can be rejected with a reason before the work starts. A rejected ticket can be reopened. An Admin can change these steps.
A problem report never changes the status of the equipment; that happens through maintenance or asset management.

## Maintenance status

```
Requested → Scheduled → In progress → Awaiting approval → Completed
                          ↕     ↑______ returned ______|
                   Pending / On hold
```

The asset is *Under maintenance* from the start until the report is approved. Then it is available again, goes back to its holder, or
is marked as damaged. Finishing the maintenance does not close the ticket; that follows the steps above.

## Reports

*Reports* contains 68 reports about inventory, warranties, suppliers, stock, allocations, returns, transfers, tickets,
technician work, response times, feedback, maintenance, employees, activity and audit. Set the filters, choose *Apply*, then *Print*, *Excel*, *PDF* or *CSV*.
Click a column title to sort. The last line adds up all rows, not only the visible page.
The export uses the same filters and is recorded in *Report exports*. One PDF holds up to 1,000 rows (about 500 when the report has many columns), a print 2,000, Excel 20,000 and CSV
100,000; the export says when there are more. You see only the reports and branches your role allows.

## Analytics

Shows patterns: most used and most repaired assets, frequent problems, consumption, workload and cost. The label tells how sure a figure is:
**Measured** is counted from the records, **Calculated** uses a formula, **Estimate** is a projection, such as how long the stock lasts.
The figures show what happened. They do not prove why.

## Notification settings (Super Admin)

Switch on e-mail, send a test, change the e-mail texts, see what was delivered, and choose how often the automatic jobs run.

*Backup* is one of these jobs: once a day, kept for 14 days at the start. If it fails, you get a notification. The technical contact copies the files to
another place.

## Audit log

Shows who did what, when and from which address, with old and new values. Nobody can change it in the application.
