# User acceptance test (UAT)

For the people at AAIB who try the system before it is introduced, and for the person who organises it. No technical knowledge is needed.

**State: not carried out yet.** All result fields are empty on purpose. Only the named people of AAIB may fill them in and approve.

## 1. Preparation

| Who | What |
|---|---|
| Organiser | One tester for each role, better two; people who do this work today. Two branches, so that transfers can be tried |
| Technical contact | A test system with its own database, not the later production database. One personal account for each tester; do not share accounts |
| Technical contact | Enter branches, departments, about 20 real assets and 10 articles in stock |
| Tester | A computer, and one phone for each branch. [USER_GUIDE.md](USER_GUIDE.md) at hand |

Suggested time: half a day for each role, and one day for the common workflows. Start with the workflows in section 3, because several roles work together there.

**How to fill in a result.** Write what really happened under *Actual result*. *Pass* only if everything in *Expected result* happened. If not, choose *Fail* and note the time, the number of the
record and, if possible, a picture of the screen.

## 2. Form

Copy this form for each test:

| Field | |
|---|---|
| Tester Name | |
| Role | |
| Test Date | |
| Test Scenario | (number and text from below) |
| Expected Result | |
| Actual Result | |
| Pass / Fail | |
| Comments | |
| Approval (name, date, signature) | |

## 3. Common workflows

| No. | Test scenario | Expected result | Actual result | Pass / Fail | Tester, date | Comments |
|---|---|---|---|---|---|---|
| WF-A | Equipment request: Staff requests → Branch Manager approves → Inventory Officer issues | Asset is *allocated* to the employee; each step is notified; allocation and asset history show it | | | | |
| WF-B | Return: Staff requests the return → Inventory Officer inspects | Good condition: available again. Damaged: not available, maintenance can be requested | | | | |
| WF-C | Ticket: Staff reports → Admin assigns → Technician solves → Staff closes and rates | Every step has a time; everybody involved is told | | | | |
| WF-D | Maintenance: from a ticket → plan → work with a spare part → report → approval | Stock of the part is lower; asset is available only after the approval; ticket stays open until it is closed | | | | |
| WF-E | Transfer: Inventory Officer requests → manager of the sending branch reviews → Admin approves → sent → manager of the receiving branch confirms | Asset or quantity changes the branch only on arrival; both branches are told | | | | |

## 4. Tests for each role

### Super Admin

| No. | Test scenario | Expected result | Actual result | Pass / Fail | Tester, date | Comments |
|---|---|---|---|---|---|---|
| SA-01 | Create a role, give it two permissions, assign it to a test person, sign in as that person | Only the menu entries of these permissions are visible | | | | |
| SA-02 | Take the permission away again | The page is refused at once, without a new sign-in | | | | |
| SA-03 | Notification Settings: send a test e-mail | The message arrives (needs the mail server of AAIB) | | | | |
| SA-04 | Audit log: find your own changes from today | Person, time, old and new value are right | | | | |

### Admin

| No. | Test scenario | Expected result | Actual result | Pass / Fail | Tester, date | Comments |
|---|---|---|---|---|---|---|
| AD-01 | Add an employee with a temporary password; sign in as this person | A new password must be chosen first | | | | |
| AD-02 | Deactivate the employee while they are signed in | The next click leads to the sign-in page | | | | |
| AD-03 | Assign a ticket with due date and instructions | Technician is told; the requester does not see the instructions | | | | |
| AD-04 | Approve a branch transfer and a stock adjustment | Status changes; you cannot approve your own adjustment | | | | |
| AD-05 | Plan a maintenance job, later approve the technician's report | The asset is available again only after your approval | | | | |

### Inventory Officer

| No. | Test scenario | Expected result | Actual result | Pass / Fail | Tester, date | Comments |
|---|---|---|---|---|---|---|
| IO-01 | Register a real asset with serial number, warranty and picture | It gets an asset number; the same serial number is refused a second time | | | | |
| IO-02 | Create a purchase, receive only a part of the goods, then the rest | Stock grows by the received quantity each time | | | | |
| IO-03 | Try to issue more than is in stock | Refused; the stock is unchanged | | | | |
| IO-04 | Issue equipment for an approved request | Employee is told; the asset shows its holder | | | | |
| IO-05 | Inspect a return with damage | The asset is not available | | | | |
| IO-06 | Compare the stock report with a count of five articles on the shelf | Quantities are equal | | | | |

### Branch Manager

| No. | Test scenario | Expected result | Actual result | Pass / Fail | Tester, date | Comments |
|---|---|---|---|---|---|---|
| BM-01 | Approve one equipment request and reject another | Reason is required for the rejection; the employee is told | | | | |
| BM-02 | Try to open a record of another branch by its address | Not found | | | | |
| BM-03 | Review an outgoing transfer; confirm the arrival of an incoming one | Only possible for the own branch; the other branch is told | | | | |
| BM-04 | Assign a ticket of the branch to a technician | Technician is told | | | | |
| BM-05 | Compare the branch report with your own records | Figures are right | | | | |

### Staff

| No. | Test scenario | Expected result | Actual result | Pass / Fail | Tester, date | Comments |
|---|---|---|---|---|---|---|
| ST-01 | Request a piece of equipment | Request has a number and can be followed | | | | |
| ST-02 | Report a problem with a picture, from a phone | Ticket is created; the picture is visible | | | | |
| ST-03 | Answer a question of the technician, then rate the solution and close the ticket | Technician sees the answer; rating is stored once | | | | |
| ST-04 | Request the return of equipment | It stays on your name until it is inspected | | | | |
| ST-05 | Use *Forgot password* | The link arrives and works once (needs the mail server) | | | | |

### Technician

| No. | Test scenario | Expected result | Actual result | Pass / Fail | Tester, date | Comments |
|---|---|---|---|---|---|---|
| TE-01 | Accept a ticket, write a public reply and an internal note | The requester sees only the reply | | | | |
| TE-02 | Put the ticket on hold, continue, solve it | The requester is told; the history is complete | | | | |
| TE-03 | Maintenance: take a spare part from stock, return an unused one | Stock is right after both steps | | | | |
| TE-04 | Fill in the checklist and send the report | Admin or Branch Manager can approve or return it | | | | |

### Auditor

| No. | Test scenario | Expected result | Actual result | Pass / Fail | Tester, date | Comments |
|---|---|---|---|---|---|---|
| AU-01 | Open lists, reports and the audit log of all branches | Everything can be read | | | | |
| AU-02 | Look for buttons that change something | There are none, except for your own profile | | | | |
| AU-03 | Export one report as PDF, one as Excel, and open them | Same figures as on the screen; the export is recorded | | | | |

## 5. Checklist for every tester

| # | Point | Yes / No | Comment |
|---|---|---|---|
| 1 | Sign in, sign out, change the password | | |
| 2 | The menu shows only what the role needs | | |
| 3 | The dashboard figures are right | | |
| 4 | Records can be found by search and filter | | |
| 5 | A new record can be created without help | | |
| 6 | Wrong or missing entries are explained in clear words | | |
| 7 | Status names match the words used at AAIB | | |
| 8 | Notifications arrive and lead to the right record | | |
| 9 | Pictures and documents can be added and opened | | |
| 10 | Reports contain what AAIB needs today | | |
| 11 | PDF and Excel files can be opened and printed | | |
| 12 | Records of other branches are not visible, except where intended | | |
| 13 | The pages can be used on a phone | | |
| 14 | The pages open fast enough in the branch with the slowest connection | | |
| 15 | The tester could do the work with this system from tomorrow | | |

## 6. Faults

| Severity | Meaning | Consequence |
|---|---|---|
| Critical | Wrong data, or somebody sees what they must not see | No start until it is corrected and tested again |
| High | An important task cannot be done | Correct before the start |
| Medium | Possible in another way | Date is agreed |
| Low | Wording, appearance | Collected for later |

| No. | Test | What happened | Severity | Reported by, date | Corrected on | Tested again by |
|---|---|---|---|---|---|---|
| | | | | | | |

## 7. Decision

Suggested rule: all workflows in section 3 passed, no critical or high fault open.

| Role | Name | Accepted / not accepted | Conditions | Date, signature |
|---|---|---|---|---|
| Responsible for the inventory | | | | |
| Responsible for IT support | | | | |
| Representative of the branches | | | | |
| Management of AAIB | | | | |
