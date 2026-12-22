# Changelog

All notable changes to Nuvis ERPX. Versions are stamped automatically on each
release build (see `src/Support/AppVersion.php`); dates are Fiji time.

## [Unreleased] - 2026-12-03

### Demo walkthrough fixes

- Email Payslip: typing something that is not an email address (for example "not-an-email") went to the mail server and came back as "Failed to send payslip email. Please check SMTP settings." It now says "Enter a valid email address, for example name@company.com." before anything is sent.
- Journal list: "Reverse" was offered on journals that had already been reversed (the server refused it with "already reversed by ..."). It is now hidden once a journal has a reversal.
- Journal approvals: a held vendor bill, supplier payment, payroll run or payroll remittance also showed up in the "manual journals waiting for approval" list, so its journal could be approved or returned on its own and get out of step with the bill. The manual list now holds manual journals only.
- Leave requests: a date that does not exist, like 31 April, is now refused instead of rolling into the next month.
- Leave balances: policies, entitlements, adjustments and public holidays now refuse numbers like 1e2 and dates that do not exist (31 April), instead of saving them or failing with a vague message.
- Shift types: a second shift with the same name (in any letters) is refused, and the break must be whole minutes, not 1e1 or 5.7.
- Salary components: a space-only code or name, an unlisted type, a default amount like 1e3 or text, and a repeated code are refused; assigning a component refuses amounts like 1e3 and dates that do not exist.
- Staff loans: an amount like 1e3, an instalment that rounds to zero and a pay-out date that does not exist (31 April) are refused.
- Payroll: a run with a pay date or period that does not exist, an unknown pay frequency, or amounts like 1e3, text or negative numbers is refused, and payroll rules refuse an effective date that does not exist.
- Audit log: the From/To date filters printed whatever was in the web address straight into the page, so a crafted link could run script in an admin's session. They now accept only real dates and are escaped.
- Passwords: changing your own password now needs 8 to 72 characters (it only asked for 6), refuses a blank or space-only password and one that matches the current one, and a user saved by an admin gets the same rule instead of accepting any password. Odd form data no longer crashes the change.
- Contracts: saving now refuses a space-only title, a customer from another company, an amount like 1e3 or zero, a missing or non-existent start/end date, an end date before the start, a status, frequency or tax rate outside the lists, and editing a contract that is not yours.
- Small fixes: an admin no longer gets two bell notices for their own sign-in; a webhook with the retries box left blank uses 5 instead of 0, and bad or too-large retries are refused instead of trimmed; a workflow "send email" action refuses a bad address when saved; payment reminder days that are not whole numbers from 1 to 365 (or more than six) are refused instead of silently dropped.
- Companies (super admin): saving refuses a space-only name or code, a code with spaces or symbols, a code already used in other letters, a bad email, a status other than Active/Inactive, and editing or deleting a company that does not exist (it used to report success).
- Plans (super admin): saving refuses a space-only name, a code with spaces or symbols (it used to be silently cleaned) or one already used, a price like 1e3 or negative, limits that are not whole numbers, and an unlisted billing cycle or status (they used to be quietly replaced); assigning a plan refuses a company or plan that does not exist, an unlisted status (it used to become Active) and an expiry date that does not exist; deleting a missing plan no longer reports success.
- Platform billing (super admin): a tenant invoice refuses dates that do not exist, a due date before the invoice date, quantities or prices that are text, 1e3 or negative, a tax rate above 100 (it used to be trimmed), an unlisted product (it used to become ERPX) and a line with a bad quantity (it used to be dropped without a word); recording a payment refuses an amount like 1e1 and a date that does not exist.
- Sign-in pages: new NuvisERPX logo shown whole (no cropped X, no half-hidden corner logo), blue to light blue panel instead of dark, a shine and glow on the logo, and the company-separation line replaced with a cloud/SaaS line.
- Customer portal sign-in, activation, forgot and reset forms now answer "failed" instead of crashing (500) or warning when a field arrives as a list.
- Removed a leftover admin page (journals/update_status) that printed its id from the address bar without escaping; a test now guards every admin page against raw address-bar values. FNPF and EMS download file names keep only safe characters.
- Customers and suppliers: refuse a blank name, a blank code on edit, a repeat code in other letters, an unlisted type or status, an email that is not an address, values too long for the column, and editing an item that is not this company's; text is trimmed.
- Purchase orders: totals are worked out from the lines (not trusted from the browser); refuse unreal dates, an expected date before the order date, another company's warehouse or vendor, a status other than Draft/Confirmed, a discount above the order, bad line quantities/prices/tax rates, an order with no lines, and editing a received/billed/cancelled order; editing another company's order id no longer rewrites that company's lines.
- Vendor bills: every check now runs before anything is booked to the ledger; totals (and so the journal) are worked out from the lines, not trusted from the browser; refuse unreal dates, a due date before the bill date, an unlisted status, another company's vendor, a bad discount, bad line quantities/prices/tax rates and a bill with no lines; editing another company's bill id no longer rewrites that company's journal entry.
- Receiving goods: refuses an unreal receipt date, quantities that are not plain numbers (1e3, text, negative), list values, over-long notes, and orders that are received, billed or cancelled; a refused receipt leaves no receipt, stock or order change.
- Supplier payments: refuse an unreal payment date (31 February no longer rolls over), amounts, tax withheld and per-bill amounts that are not plain numbers (1e3, text, negative), and list values; a refused payment leaves no payment, journal or bill change.
- Credit and debit notes: the note and refund dates must be real dates (31 April no longer rolls over), and list values in any field are refused instead of crashing.
- Actions that take a record id (void, delete, approve, cancel, etc.): an id sent as a list (id[]=2) used to be read as 1 and acted on record 1; it is now read as 0, so nothing is touched.
- Saving an invoice: refuses an unreal invoice or due date (31 February no longer rolls over), a due date before the invoice date, a status a form cannot send (a new invoice saved as paid, or as anything but draft/unpaid), an invoice with no lines, line quantities/prices/discounts/tax rates that are not plain numbers, over-long invoice numbers and list values.
- Sales orders, quotes and proformas: the customer and warehouse must be this company's, dates must be real, the type and status must be ones the form sends, every line needs plain numbers, an order needs at least one line, the discount cannot exceed the order, and the totals are worked out from the lines instead of trusted from the browser; list values are refused.
- Customer receipts: refuse an unreal receipt date (31 February no longer rolls over), amounts and per-invoice amounts that are not plain numbers (1e2, text, negative), over-long method/reference/notes, and list values; a refused receipt leaves no receipt, journal or invoice change.
- Chart of accounts: a list in the name, code, type, description or other field is refused (it used to be saved as the text "Array"); over-long text and a status other than 0/1 are refused; editing or deleting an account or group that is not this company's says "not found" instead of success; a nested list in a bulk selection (accounts, expense claims, payroll, price lists, inventory) is ignored instead of being read as record 1.
- Manual journals: a 31 February journal, auto-reversing or reversal date, text or 1e3 in a debit or credit, a list where a single value belongs (account, narration, status, id) and over-long text are refused; a status other than draft or posted is refused; opening balances get the same checks.
- Expense claims: a 31 February expense or payment date, 1e3 or text as an amount, a list where a single value belongs (employee, category, amount, note, reason, category id) and an over-long description are refused; a category edit of a category that is not yours says "Category not found."; ids read as lists in another 36 places in Master.php and Dashboard.php now read as 0 (the guard test also catches the `(int)($_POST[…] ?? 0)` form).
- Fixed assets: a 31 February purchase, warranty, depreciation-start or disposal date, `1e3`/text/negative in a price, rate, life, cost limit, residual or proceeds, a rate over 100, a residual above the price, an unknown method or status (a save can no longer mark an asset disposed), a list where a single value belongs, over-long text and an edit or delete of another company's asset are refused. A disposal sent with `id[]=…` used to dispose asset 1. Deleting an asset that does not exist now says "Asset not found."
- Bank reconciliation: a 31 February statement or line date, `1e3`/text in a balance or line amount, a list where a single value belongs, over-long notes/descriptions/references and a draft journal as a match are refused, and a bad row refuses the whole statement batch. A finalized reconciliation is now really locked (its lines cannot be unmatched or deleted and it cannot be deleted); finalizing twice, reopening one that is not finalized, and updating, deleting, unmatching or reopening something that does not exist now say so instead of reporting success.
- Price lists: a list where a single value belongs (id, name, status, product, price, quantity, customers) is refused, so a list id no longer renames or reads prices for list 1 or customer 1; a name over 100 characters is refused instead of silently cut; a quantity or price too big for its column says so; removing a price that does not exist, or assigning customers that are not yours, now says so instead of reporting success.
- Delivery notes: a 31 February delivery date, a list as the order id (it used to deliver against order 1), warehouse, notes or a line quantity, `1e1`/text/negative quantities, another company's or a missing warehouse, and notes over 500 characters (they were silently cut) are refused. A quote's valid-until date must be a real date, and a list as the receiver name, signature, email or valid-until date is refused.
- Stock: adjustments, transfers, warehouses and stock counts refuse lists, text/"1e3" quantities, over-long notes and references, a 31 February count date and counts for products not on the count, instead of acting on product 1 or cutting the text.
- Landed costs and batches: a charge typed as 1e1 or 0x10, a list as the receipt, amount, description, date or notes, a description or notes that were cut instead of refused, a 31 February cost date, an unknown spread basis, and (on a stock-in) a batch number over 60 characters or an expiry that is not a real date are now refused with a clear message instead of being kept in a changed form.
- Employees, attendance and leave: a list in any field (a list as the id used to edit employee 1, and a list as the name saved a nameless employee), pay or opening figures typed as 1e3 or negative, text longer than its field (code, names, phone, department and so on) and a leave reason over 1,000 characters are refused instead of being stored changed or cut.
- Payment reminder settings and VAT returns: a late fee or cap typed as 1e1/0x10 or negative, late-fee days that are not a whole number, an unknown fee type, a list in any field, a note, reference or void reason longer than its limit (they were cut), and a return period or filing date of 31 February are now refused. Voiding a return with a list as the reason no longer records "Array".
- Custom fields: a field definition refuses a list in any box and a code, label or choices that are too long; a value typed into a number field must be a plain number (1e3 and 0x10 are refused); a list or a value over 2,000 characters in a custom field is refused instead of being stored as "Array". Deleting a field with a list as its id no longer deletes field 1. API customer create: a list as the name, email, TIN, phone or address is refused instead of making a customer named "Array".
- Custom fields: deleting a field that does not exist, or with a list as its id, now says it failed instead of reporting "deleted".
- Payroll: retroactive pay and payroll remittances refuse an amount typed as 1e3 or 0x10 (it used to pay 1,000), a 31 February date, a list in place of an employee or bank account, and a reason, reference or note that was too long (it was cut). Salary payments refuse a 31 February date and a list as the bank or run. Shift types and rosters refuse a list in any box (a list as the employee used to roster employee 1; a list as the name made a shift called "Array").
- Roles, API keys and workflows: a list in any box (it made a role, key or workflow named "Array", or an edit of record 1/nothing that still said it worked), a name over 150 characters, a workflow description over 255, an unknown "all/any" match, a status other than active or inactive, and editing a role, key or workflow that does not exist are now refused with a clear message.
- Staff logins: a list in any box of the user form (it saved a first name, last name or username of "Array"), a name or email longer than its field, and a status other than active or inactive are now refused with a clear message.
- Currencies, tax rates and budgets: a list in any box (it saved a currency named "Array", or edited or deleted currency 1 or tax rate 1), a currency name over 100 characters, symbol over 10 or rate of a million or more, a tax rate name over 150, an unlisted "applies to" (it was quietly changed to both), a budget year starting on 31 February, and editing or deleting a currency or tax rate that does not exist are now refused with a clear message.
- CRM deals, follow-ups, contacts and quote declines: a list in any box (it saved the text "Array" or edited deal, follow-up or contact 1), titles, subjects, names, notes and decline reasons that were silently cut short are now refused when too long, an unlisted stage, lead source or activity type (quietly replaced before), a probability outside 0-100, a follow-up due date such as 31 February, and editing, moving or deleting a deal, follow-up or contact that does not exist now say so instead of reporting success.
- Redis: now connects over TCP with a password (host, port, password and database from System Settings > Redis), matching how the hosting panel provides it. The old socket file, the ~/.redis.on start flag, the background watcher and the "Start Redis daemon" button are gone, and a failed connection now says whether the password or the address is the problem.
- Helpdesk: a list in any box of the ticket or reply form (it edited or deleted ticket 1, or stopped the reply with an error), a subject over 250 characters or a message over 5000 (cut short before), a blank reply, an unlisted status on a reply (ignored before), and service-target hours written like 1e1 are now refused with a clear message.
- Company profile, company email (SMTP), default accounts and the company administrator's details: a list in any box (it saved the text "Array" or chose account 1), over-long names, numbers, addresses, passwords and labels that were silently cut short or caused a database error, and an unlisted email encryption (quietly changed to TLS) are now refused with a clear message.
- Customer statements and notifications: emailing statements with an "as at" date such as 31 February (it rolled into March) or text (it quietly became today), a covering note over 1000 characters, or a list in any box of the form is now refused with a clear message, and a list as the id in the notification bell no longer marks notification 1 as read.
- Employee and customer portals: a list in the leave form or the employee sign-in, activation and password forms (it became the text "Array"), a leave date such as 31 February that passed the live check, a leave reason over 500 characters (cut short before), and a list as the id of a payslip, invoice, receipt, leave attachment or proposal (it opened record 1) are now refused or ignored cleanly.
- Health check: the disk rule is now HEALTH_MIN_DISK_FREE_PCT (default 10, 0 = off) because shared hosting reports the whole server disk, not the account quota.
- Developer > Deployment Guide: docs/DEPLOYMENT.md is readable inside the app (super administrator only), rendered by a small safe markdown renderer.
- Deployment guide: how to find out why /health.php says degraded (php health.php or the X-Health-Token header, with a problem-by-problem table), and where Redis, ready-made roles and the invoice template live.
- Purchase orders: only a draft can be deleted (and only if nothing was received or billed); confirmed or sent orders are cancelled instead. Warehouses can be deleted when never used. Developer guide no longer mentions the VMS inspector.
- Default access levels: every new company is given ready-made roles (Accountant, Sales Officer, Purchasing Officer, Warehouse Officer, HR Manager, Employee, plus the new Manager and Read Only); existing companies get them once when they open the Users or Roles page, and a company's own edits or deletions are kept. A new user starts on Read Only.
- Enterprise finish for the whole admin: a new stylesheet (loaded last) gives every page a calmer, denser look with ledger-style tables (quiet header band, tabular figures), refined cards, forms, tabs, modals and top bar, and labelled side menu sections. It follows each person's accent, side menu style and dark mode. Navy is added as an accent and is now the default for people who have not chosen one.
- Redis setup now lives only under Developer > Git Update > Redis (host, port, database, password, cache lifetime, enable switch), with every value checked before saving and the saved password never shown; the Redis card is gone from System Settings. The Flush button on the Developer page now works (it called an action that did not exist).
- Vendor bills: Save as Draft and Post Bill (with a confirmation), a Posting column (Draft, Posted, Pending) and a Show filter on the list; a draft bill now keeps its ledger entry as a draft (it was counted in the ledger straight away), and a posted bill can no longer be saved back to a draft.
- Invoice and receipt template: the template page is now "Invoice & Receipt Template" and also sets the receipt (live preview with an Invoice/Receipt switch) and has a footer text box (up to 1000 characters) that prints on invoices and receipts. Receipts follow the chosen layout, colours and font on screen, and the invoice and receipt PDFs now follow the layout, font, text colour and background too (before, only the header colour applied). The two signature lines are removed from the receipt; it still says it is valid without a signature.
- Help text for Invoicing now describes drafts and posting. A list as the customer id in the customer portal activity log (it showed customer 1's log) and in the browser error logger (it stored "Array") is now refused.
- Invoices: new invoices can be saved as a draft or posted. "Post Invoice" asks for confirmation (it is recorded in the ledger and can no longer go back to a draft), and "Save as Draft" keeps it out of the ledger, receivables, statements and receipts. The invoice list has a Posting column (Draft or Posted) and a Show filter (all, draft, posted, unpaid, part paid, paid, cancelled); a draft row offers "Review and post" and no longer offers Send Email or Record Receipt. A posted invoice cannot be saved back to a draft.
- Settings actions: a list or unlisted document type in the approval settings silently changed the journal approval policy instead; removing a payroll rules version with a blank or impossible date wiped all company rules back to the preset; a list as the period-lock note was saved as "Array"; a list as an invoice template colour, font or layout crashed the save; and deleting a salary component that does not exist reported success. All are now refused or reported as not found.
- Company admin (developer): a list as the company id (it edited company 1), as the status, modules tick or billing-owner tick, an email over 150 characters and an address over 1000 characters are now refused instead of changing the wrong company or failing at the database.
- Report and list pages: a list in a report date (opening the page with `?from[]=1` crashed it with a 500), a date such as 31 February (it rolled over into March), and a list as a record id, month, search text or type in the address (an id list opened record 1) now fall back to the default or are ignored cleanly. Covers the financial and aging reports, statements, the leave balances, budgets, withholding and payroll accounting pages, and the journal, account, payment and sales order forms.
- Products: refuse a blank name, a blank code on edit, a repeat code in other letters, prices/stock/reorder typed as text, 1e3 or negative, values too big for the column, an unlisted status, editing or deleting an item that is not this company's; text is trimmed.
- Support tickets: a ticket needs a real subject and a priority and status from the lists, its customer and assignee must belong to your company, and editing a ticket that is not yours is refused.
- CRM opportunities: a deal needs a real title, an amount that is a plain number of zero or more (text and negatives used to save as 0 or minus), a real close date, and a customer from your own company.
- Invoice template: colours must be plain hex colours, fonts and layouts one of the listed ones (nothing else is saved or reaches the invoice page's styles, including the ?color= and ?view= links).
- Company email settings: the port must be 1 to 65535, the SMTP host must be a plain server name, and a host on the server's own private network (127.0.0.1, 10.x, localhost) is refused.
- Closing the books: the lock date must be a real calendar day typed as a plain date (31 Feb and "2026-01-31abc" are refused instead of being stored).
- Exchange rates: a rate typed as 1e3 or 0x10 is refused, an impossible date (31 Feb) is refused.
- Currencies: a currency needs a three-letter code, a name and symbol (spaces do not count) and a rate above zero (0 used to be saved as 1, text as 0), and the same code cannot be added twice.
- Tax rates: a rate typed as 1e1 or 0x10 is refused (plain numbers only), names that differ only by capitals count as duplicates, and a save without "applies to" defaults to both.
- Account groups and accounts: a name or code that differs from an existing one only by capitals or stray spaces is now refused as a duplicate.
- Users: an existing login's email can no longer be blanked on edit (it silently dropped the verification and left no address).
- Journals list: company administrators and journal approvers now see every journal in the company (it used to show only their own, so an approved journal never appeared).
- Users: a login now needs a real first name, last name and username (spaces do not count), and the username is saved without stray spaces.
- Roles: a role could be created with a name of only spaces, so it showed up in the list with no name. The name is now required and trimmed.
- Workflows: a "call a URL" action could be saved with a private or unusable address (for example http://127.0.0.1/hook). It was blocked when the workflow ran, so it just failed every time. The address is now checked when the workflow is saved, with the same message the webhook form gives.
- API keys: a key could be created with a name of only spaces, so it showed up in the list with no application name. The name is now required and trimmed.
- Budgets: a bad amount was reported as "Account #115" (an internal number); it now names the account and month. An amount typed as "1e3" was read as 1000; amounts must now be plain numbers.
- Warehouses: a name made only of spaces was accepted and created a warehouse with no name, and the same name could be added twice. The name is now required, trimmed, and cannot repeat one the company already has (or the built-in main warehouse).
- Stock count: a count typed as "1e3" was saved as 1000 and would have posted a +981 difference. Counts must now be plain numbers (digits with an optional decimal point and thousands commas).
- Invoice form: a row added with "Add Row" had no "+ Create new item..." option, and items created while writing the invoice appeared only in the rows that already existed. New rows now copy the first row's item list, so both work in every row.
- Quick-add customer on the invoice form: it put a random three-digit code in the form (CUST-857), so two customers could clash and the user got "Party Code already exists". The form now leaves the code blank and the server numbers it like every other customer (CUST-YYYYMM-n); blank-code vendors still get VEN-n. Custom-field dates now show as 05 Dec 2026 like other dates on the page.
- Support tickets: a ticket could be created and replied to but never removed, so test and mistaken tickets stayed on the list for good. The ticket list now has a confirmed Delete, which removes the ticket together with its replies and custom-field values.
- Reason and email dialogs: pressing OK with nothing typed (declining or voiding a quote, returning or rejecting a journal, bill, payroll run or claim, voiding a tax return, emailing a document) used to close the dialog and do nothing, with no message. The dialog now stays open and says what is missing. The optional tax-authority reference is still allowed to be blank.
- Invoices: there was no way to cancel a posted invoice from the screens, although deleting one said to cancel it first. The invoice list menu and the invoice page now have "Cancel invoice", which reverses it in the ledger, returns its stock and leaves it on record as cancelled; a cancelled invoice can then be deleted. An invoice with receipts or credit notes against it is refused with the reason. A failed delete now shows the real reason instead of "An error occurred".
- API keys: the key form had no tick boxes for "Post journal entries" (write_journals) or "Read payroll" (read_payroll), although the API asks for both. A key could only reach those by being given full access. Both can now be ticked, and a test checks that every permission the API asks for can be ticked.
- Fix: the invoice, customer, asset and ticket forms (and the invoice, asset and ticket pages) failed with a server error after the extrafields release, because the extra-fields block looked for an app component that pages do not have. It now uses the page's own connection and settings. The test covers building the block the way a page does.
- Custom Extrafields now work. Before, a field could be defined in Settings but never appeared anywhere and nothing was saved. Fields defined for invoices, customers and suppliers, fixed assets or support tickets now show under "Additional details" on that form, are checked when saved (required, a number, a real date, one of the listed choices) and are shown on the invoice, asset and ticket pages. Defining a field is stricter too: a code used twice gives a plain message instead of a database error, a choice field must list its choices, and a code like "PO Number" becomes po_number.
- Forms in pop-up windows that stop on their own check before sending (for example saving a workflow with no action) left the Save button stuck on "Saving…" for 15 seconds, so the person had to close and reopen the window to fix the problem. Save is now given back straight away.
- Webhooks and workflow "call a webhook" steps could be pointed at the server's own network (localhost, private ranges, the cloud metadata address), and the delivery log would show whatever came back. Addresses are now checked when saved and again when sent: only http/https, no login in the address, and every address the name resolves to must be public. The checked address is pinned for the call so a name cannot be switched to an internal address in between. Webhooks already saved with an internal address now fail with a clear reason in the delivery log.
- API keys: a key made with chosen permissions (for example read products only) was being saved with an empty list, and an empty list means full access, so every scoped key could read everything. Keys now keep exactly the scopes chosen, a key with none chosen is refused, and only a super administrator can issue full access. New keys start with nothing ticked. Older keys with no scopes are labelled "Full access (older key: edit to set scopes)" in the list; they keep working until someone edits them.
- Dialogs that ask for a reason, email address or reference (return a journal or payroll run, reject or void a claim, void a VAT return, decline or extend a quote, email an invoice, receipt, payslip or statement, and the VAT filing reference) now use the app's own input box instead of the browser's pop-up. Some browsers drop the pop-up silently, which left the button doing nothing. A test now stops the browser pop-up creeping back.
- Staff loans: paying out a loan or advance failed with "A journal needs at least two lines". The payout journal now posts (Dr Staff Loans Receivable, Cr Bank) and is covered by an end-to-end test.
- Deleting an employee now also switches off their staff login (developer accounts are left alone), the same as it already did for the portal login.
- Resending a sign-in link is no longer offered, or accepted, for someone who has left or whose staff login is switched off.
- Leavers: when someone has left (made inactive, or their leaving date has come) but still has a staff login, the Employees list flags it, and HR or an administrator can switch it off with one click and a confirmation. Nothing is switched off automatically, and the action refuses current employees, other companies' logins and developer accounts.
- Staff logins also work on the employee portal: someone with a staff login linked to their employee record can sign in at the portal address with the same username (or email) and password, and sees only their own payslips and leave. It never opens the main app. A disabled login, a leaver, a login not linked to an employee, or one still waiting for its first password is refused, and wrong guesses are throttled the same way. Change Password is hidden there because it is changed from My Account.
- Resending a sign-in link now says a link was sent instead of that a login was created.
- One place to give someone access: the new-employee form has a **System access** choice (no login, self-service only, or staff login with a role), and the Employees list has **Give staff login** and **Resend sign-in link**. A staff login is created without anyone typing a password: the person is emailed a link, opens it and chooses their own (the link works once, expires in 7 days, and cannot reset an account that already has a password).
- Ready-made roles (Accountant, Sales Officer, Purchasing Officer, Warehouse Officer, HR Manager, Employee) are copied into a company the first time they are used. After that they belong to the company and can be edited freely without affecting any other company.
- Giving someone a staff login, or changing their role on the user form, is limited to access the person doing it holds themselves, so user management can no longer be used to hand out more than you have.
- A company's own administrator (anyone with the user-management permission) can now edit that company's roles, but can only give a role permissions they hold themselves. Disabled boxes in the role editor show what they cannot grant. Creating roles across companies and the permissions matrix stay with the developer.
- HR access made clearer: the Employees list shows each person's staff login (username and role) and no longer offers a portal invite to people who already have one; the user form explains Employee vs Staff login vs Portal and suggests the employee with the same email; one employee can no longer be linked to two logins (checked on the server, and already-linked employees are greyed out in the picker).
- Every admin confirmation now uses the app's own dialog instead of the browser's confirm box (about 40 places: deletes, voids, reversals, payroll payments, stock counts, imports and more), through one shared `nvConfirm()` helper.
- Chart of accounts: automatic account codes can no longer collide. When the next code ran past the top of a band (for example after 5990), new accounts all got 5998; they now take the next free code. This is why Employer Levies Expense and Employer Pension Expense shared a code.
- Stock movements: entering a stock-in cost different from the product's cost price now says that the product cost price is unchanged while inventory accounting is off, and the form explains what the unit cost does.
- Quotes & orders list: the type badge reads SALES ORDER instead of SALES_ORDER.
- CRM Contacts: the add/edit form was hidden for role-based users (the page checked a permission key that does not exist). It now follows the create/edit permissions; the purchase-order quick-add for new suppliers and items had the same slip and is fixed. A test now guards against it.
- Customer statements (on screen and PDF) now show the company website, TIN, VAT number and a "How to pay" block from the company profile's bank details.
- The on-screen and printed delivery note now carries the company letterhead (name, address, contact, website, TIN, VAT). Confirm for delivery, revise quote, invoice delivered goods and cancel delivery note use the app's own confirm dialog.
- CRM: converting a won deal to an invoice now uses the company default sales tax rate, treating the deal value as VAT-inclusive (it used to add no tax at all).
- Invoices: the invoice list warns when invoices are missing from the ledger (Accounts Receivable would be short) and offers a "Post to ledger" repair; the false "Online Payments Active: Visa, Mastercard…" badge is gone from the invoice form; invoice lines stack as cards on phones instead of scrolling sideways; a second customer or vendor with the same name is refused with a pointer to the existing one.
- Customers/Suppliers: the portal invitation button asks with the app's own dialog instead of a browser confirm box.
- Quotes and Customers/Suppliers: Confirm Sale uses the app's own dialog, an open proforma shows OPEN instead of PROFORMA twice, and a new party's automatic code switches to VEN- when its type is Vendor.
- Quotes and proforma invoices: the on-screen and printed header shows the company's own letterhead (name, logo, address, contact, TIN/VAT) instead of the platform's name and contact details.
- Supplier payments and credit-note refunds: the "Paid from" list shows only bank and cash accounts (not every ledger account), and the server refuses any other account.
- Receipts: typing the amount received now fills the customer's open invoices oldest first; a receipt saved with part or all of it unapplied says so instead of claiming it was allocated.
- Employee Portal: the leave form's day-count check (and other leave actions) no longer end in an HTTP 500 that blocked Submit; the portal no longer closes the shared database connection early.
- Email: message bodies are now sent quoted-printable with short lines, non-ASCII subjects are encoded and SMTP lines starting with a dot are escaped, fixing remote servers rejecting mail with "550 Maximum line length exceeded".
- Leave: the Employee Portal says plainly when no approver is set (the request waits until one is assigned), and the admin Leaves page warns managers about pending requests from staff with no approver (only a super administrator can decide those).
- Customer portal: each payment has a PDF receipt to view or download (own, posted receipts only), and staff get the same PDF from Payment Receipts > Download PDF. Receipts and the customer's invoice PDF now follow the company's own format: letterhead with TIN, VAT number and website, "How to pay" bank details, label colour and footer notes (the portal invoice PDF used to leave several of these out). The portal payment list no longer shows supplier payments.
- Emailed payment receipts now carry the PDF receipt as an attachment, built in memory and never saved on the server.
- Invoices: removed the per-line Account dropdown (it defaulted to Accounts Payable and was ignored; sales always post to the company's default revenue account). Receipts: the Bank / Cash Account list now offers only bank and cash accounts, and the server refuses any other account.
- Number boxes no longer change when the page is scrolled over them.
- New employees get the next staff number (EMP-0001, ...) suggested.
- New invoices no longer start with a made-up bank account in the notes.
- A double-submitted sign-in no longer fills the notification bell twice.

### Added
- **Customer and employee portals, refreshed.** The customer portal and the employee portal now look like the rest of Nuvis (navy, blue and gold, with the company's own logo and name), and so do their sign-in, activation and password-reset pages. A company's own portal colour still tints the buttons and the customer header. Nothing about how sign-in works has changed.
- **Portal notification bell.** Customers are told when a new invoice is issued to them and when a payment is received; employees are told when leave is approved or declined and when a payslip is posted (payslips held for approval are announced once approved). Each person sees only their own notices; they are never shown to staff or to anyone else. Run Database Updates (or `php bin/migrate.php`) for migration 060.
- **Employee payslips: year filter and year-to-date totals.** My Payslips can be filtered by year and shows gross, net and deductions for that year; Home gets a Year to date net card.
- **Notification bell.** A bell in the top bar shows an unread count and the latest notifications, refreshed every minute from the server (no outside services or libraries). Notifications belong to one company and are never shown to another. Each user is told when they sign in; company admins (and the developer) also see every user's sign-ins, failed sign-in attempts and lockouts (one alert per account per hour), invoices that are overdue or due within 3 days, and a plan that is past due or suspended. Click one to open the related page, "Mark all read", or open All notifications for the full list. Read notifications are removed after 90 days. Run Database Updates (or `php bin/migrate.php`) for migration 059.

## [Unreleased] - 2026-11-25 (7)

### Performance
- Load-tested with 50 tenants (177,000 invoices, 354,000 journal lines, 492,000 audit rows; one tenant 12 times the size of the rest). A normal tenant's pages answer in 5 to 50 ms and the largest tenant's reports in 0.4 s; no tenant's data appeared in another's, and 40 simultaneous requests all succeeded.
- Audit Logs: the Module filter list scanned every audit row of a busy company (0.55 s at 100,000 rows). A new index (migration 056) brings it to 0.05 s; the page drops from 1.07 s to 0.23 s.
- Vendor Bills now shows the newest 2,000 bills with a "Show all" link, like Invoices, Payments and Sales Orders. For a company with 40,000 bills the page was 12.6 MB; it is now 2.6 MB. Run Database Updates (or `php bin/migrate.php`) for migration 056.
## [Unreleased] - 2026-11-25 (8)

### Changed
- A2 Hosting confirmed its current shared platform does not run Redis server processes (the old `~/.redis.on` start daemon is gone; Redis needs a Managed VPS or an external Redis service). The automatic Redis check now gives up for good after one logged explanation instead of retrying and repeating the error, and the wording no longer talks about Turbo plans. Turning the checks on from Developer > Redis makes it try again.

## [Unreleased] - 2026-11-25 (7)

### Changed
- Redis is optional and the Redis tab now says so. The app itself never used Redis (sessions are files); only the Developer monitor looks at it. When the start flag has been in place 15+ minutes and the host has not started Redis (the usual sign the hosting plan does not include it), the tab shows a calm "Redis is not running, and that is OK" note with **Stop checking for Redis**, which saves `redis_auto = 0` (also turns the automatic starter and its log lines off). When off, the card reads "Not in use (checks are off)" with a button to turn the checks back on.

## [Unreleased] - 2026-11-25 (6)

### Fixed
- Redis now starts by itself. A watcher (RedisWatch, run from config.php, at most once every five minutes) checks whether Redis answers, clears a dead socket file, makes sure the A2 start flag `~/.redis.on` exists, and logs everything to `logs/php_errors.log` so it shows on Developer > Error Logs as `[Redis] ...` lines: what it did, recovery, a missing PHP redis extension, a flag that cannot be created, and - if A2 has not started Redis 15 minutes after the flag exists - an error saying Redis is only provided on A2 Turbo/managed plans and to check the plan or ask A2 support. Each message is logged at most once every six hours. Turn it off with a `redis_auto` setting of 0. The Redis tab shows the start-flag state.

## [Unreleased] - 2026-11-25 (5)

### Fixed
- Redis "Socket found but not answering" after the server move: a dead socket file copied over from the old server can sit in the home folder with nothing listening, which stops a fresh Redis from starting. The Redis tab now says so ("Dead socket file left from the old server"), and "Start A2 Hosting Redis Daemon" removes such a file (only when nothing is listening on it, never a live one) before creating the start flag. The benchmark result box is readable (white, not red on teal).

## [Unreleased] - 2026-11-25 (4)

### Fixed
- Redis showed "Socket Offline" after moving to the new A2 Hosting server because the socket path and the `~/.redis.on` start flag were fixed to the old account name. They now follow the account the app runs under (or a `redis_socket` setting if you need to override it). "Start A2 Hosting Redis Daemon" creates the flag in the real home folder and says plainly if it could not, that A2 starts Redis about five minutes later, and if the PHP redis extension is missing. The offline message now says which of these applies.

## [Unreleased] - 2026-11-25 (3)

### Changed
- The top bar shows the company you are working in ("Nuvis ERPX - Demo") instead of a fixed "Admin", which was wrong for accountants and other staff.

## [Unreleased] - 2026-11-25 (2)

### Changed
- FRCS VMS v3.0 is removed from this release and will return in a later version: no Settings menu entry, no VMS card in System & Branding, no VMS SDC Inspector in the Developer menu, the two pages are refused by direct URL, and the VMS actions (save settings, test connection, simulate, upload certificate) refuse. The code stays in place behind a single switch, `App\Support\Features::vms()`.

## [Unreleased] - 2026-11-25

### Fixed / Security
- A company (tenant) administrator no longer sees developer-level screens. The Settings menu now shows only company-level pages (My Plan, Invoice Templates, Financial Settings, Import, Currencies, Exchange Rates, FRCS VMS, Custom Extrafields, Audit Trail, Webhooks, Automation Workflows), each gated by the matching permission. Security & 2FA policy, Email Templates, System & Branding, Active User Sessions, DB Backup and Tenants / Companies are developer-only in the menu and by direct URL. The company switcher and Developer menu were already developer-only.
- Financial Settings: the installation-wide defaults (shared by every company) show for the developer only; a company administrator gets "Close the books" for their own company.
- Audit Trail hides platform-level entries from company administrators; the session list hides developer accounts.
- User form explains how to create a company administrator: Staff User with the Company Administrator role. Super Administrator is the developer tier.
- Creating a company now creates its administrator too: a Staff User (never the developer tier) holding a "Company Administrator" role of that company (all modules plus users, settings, API keys, webhooks, workflows). The form asks for the administrator's details and checks them before anything is created. Older companies get the role on demand when the developer opens the user form; to fix a company administrator who was created as Super Administrator, edit the user, choose Staff User and the Company Administrator role.

## [Unreleased] - 2026-11-23

### Fixed / Security
- Employees whose leaving date has passed are now deactivated automatically: they cannot sign in to the portal and any open portal session ends the day after the leaving date, without waiting for anyone to run a job. The record is tidied (status set to inactive, portal access removed and logged) by a sweep that runs at most once a day from the HR employee list and portal sign-in, or on demand with `php bin/deactivate-leavers.php` (optional cron).
- Portal sessions are now validated on every request: they end after 30 minutes idle or 8 hours total, and are tied to the password, so changing the password (or HR removing access) signs out every other session while the one that changed it stays signed in.

## [Unreleased]

### Fixed (accounting audit)
- Bank reconciliation could not be started: the bank/cash account lookup used a table alias that did not exist, so every account was refused and the account list was empty.
- Vendor bills chose their expense and payable accounts by name only; on a standard chart an ordinary expense bill (e.g. electricity) was debited to the Inventory asset. They now pick by account type (Purchases, then other expense accounts), only from the company's own chart, and refuse to post if the chart has no payable or expense account instead of falling back to a fixed account id.
- The VAT return ignored credit notes and debit notes, so output/input VAT and taxable sales/purchases disagreed with the VAT accounts in the ledger. Notes now reduce them and show as negative lines on the VAT report.

- Vendor bills for stock items now bring the stock in. A bill on a stock product (without a purchase order) increases the quantity and weighted-average cost, editing the bill adjusts it, and cancelling takes it back out (refused if the stock has since been sold). Previously the ledger showed the inventory purchase but the stock list and valuation stayed unchanged, so they drifted apart. Bills held for approval receive the stock when approved. Migration 055 adds `vendor_bill_stock`; run Database Updates.
- Payroll: after redundancy pay or a leave payout, the following months' PAYE was overstated because the one-off pay was counted as regular year-to-date salary. One-off pay and its tax are now left out of the year-to-date position.
- Payroll: with no rules configured, the preset FNPF employer rate was a flat 8%. It now follows the law by pay date: 10%, 8% for wages from 1 Aug 2026 to 31 Jul 2027 (Budget 2026-27), then 10% again. Companies with their own Payroll Rules Settings are unaffected.

### Fixed (employee portal audit)
- Sign-in was only limited per account. Wrong guesses are now also limited per address and per username across all accounts (the same limits as the customer portal), and an unknown username takes as long to answer as a wrong password. Invitation links are limited the same way.
- An invitation link could still be activated for an employee who had become inactive or been deleted; it is now refused.
- Signed-in portal actions (request leave, cancel, change password) skipped the security-token check. They now require it, like the rest of the app.
- The server now enforces the leave date window the form already showed (up to 60 days back and 2 years ahead), so a request cannot be backdated or set far in the future.
- Passwords that are common, or contain the part of the email before the @, are refused.
- Portal pages (payslips, details) are marked do-not-cache, so they cannot be shown again from the browser's back button after signing out.

### Fixed (HR audit)
- Leave balances could fail with a database "commands out of sync" error: a result was left unread while the next query was prepared. Each result is now read in full first.
- Employee form: a blank employee code or name, a leaving date before the joining date, a negative salary, an approver who is the employee themselves, from another company or who has left, and an email already used by another employee are now refused.
- Leave: HR-entered requests are now checked like self-service ones: an employee is required (not a deleted or other company's one), dates may not overlap the person's pending or approved leave, and must fall within their employment. Approved leave can now be cancelled by the approver or an administrator (the days go back to the balance); employees can still cancel only their own pending requests.
- Attendance: the employee must belong to the company, the status must be valid, check-out cannot be before check-in, and dates cannot be in the future, before joining or after leaving.
- Shift rosters: employee and shift must belong to the company, end date cannot precede start, a person cannot have two overlapping rosters, and a break must be shorter than the shift.
- Leavers: an employee who is inactive or deleted can no longer sign in to or use self-service (payslips, leave); deleting an employee removes their portal access and clears them as anyone's approver; employees with payroll history cannot be deleted (make them inactive); self-service invitations are refused for people who have left.
- Security: leave reasons (typed by employees in self-service), names, codes, TIN/FNPF, department and other HR fields were printed unescaped on the employee, leave and attendance pages, so a crafted entry could run script in an administrator's browser. They are now escaped.

### Added
- `tests/db/test_db_employee_portal_scenario.php`: the portal from the employee's side (activation, sign-in and lock-outs, password change, own posted payslips only, own leave only, cancelling, revoked access, date window).
- `tests/db/test_db_hr_scenario.php` and `tests/test_hr_output_escaping.php`: HR end to end (employee records, leave requests, overlaps, approval rights, cancelling approved leave and balances, attendance, rosters, leavers and self-service).
- `tests/db/test_db_payroll_scenario.php`: payroll end to end on a real chart: twelve monthly runs whose PAYE adds up to the annual tax, balanced journals, payment, tax and pension remittances clearing their liabilities, reversal and void rules, duplicate-run and period-lock protection, unpaid days, overtime tiers, redundancy, termination, tenant isolation and the dated FNPF rate.
- `tests/db/test_db_accounting_scenario.php`: an end-to-end accountant's walk-through (VAT-exclusive/inclusive/no-tax sales, receipts, bills, payments, credit and debit notes, edits, cancels, voids, period lock, stock and COGS, foreign currency with realised gain, fixed-asset depreciation, bank reconciliation, tenant isolation) asserting after each step that every journal balances, AR/AP/VAT/inventory sub-ledgers equal their control accounts, and the trial balance, income statement, balance sheet and cash flow reconcile.
### Security
- Admin form, modal and export files (e.g. `admin/invoices/manage_invoice.php?id=1`) could be opened without signing in and returned the default company's data. Every file under `/admin/` now needs a staff session (401 otherwise); employee-portal sessions are no longer treated as staff there either.
- Legacy `inc/navigation.php` echoed `?page=` into JavaScript unescaped (reflected XSS); now JSON-encoded.
- Fiscalisation `.p12`/`.pfx` certificates are stored with a random name in a web-closed, non-world-writable folder, and `uploads/.htaccess` refuses key/certificate extensions (protects certificates already uploaded).

### Fixed
- Pages felt slow after the session-expiry check was added: a link click after ~15s idle waited for a server round trip before navigating. The check now runs in the background and never delays a click.
- Developer menu no longer checks for pending database updates on every page; the result is cached for 5 minutes. - 2026-11-19

### Fixed
- **Phone layout.** The account photo was an oversized pill that spilled off the right of the top bar and hid behind the help button. It is now a small round photo; the palette moves into the account menu, "Create new" and the company picker get the room, the help button sits low in the corner, and My Plan's invoice and payment lists become stacked cards instead of cut-off columns.

### Added
- **Tenant invoices open in a window, as the real sales invoice.** On My Plan & Billing (and the developer's Tenant Invoices), View / print opens the invoice in a window with Download and Print. It is the same PDF the owner company prints from Sales, with its letterhead, TIN/VAT and "How to pay".
- **Receipts for tenants.** Every payment on a tenant invoice, including ones recorded from the owner's Sales or Payments screen, has a Receipt button that opens a receipt PDF (amount, method, reference, invoice and balance after) with Download and Print.
- **Database updates button.** Developer, Database Updates (also a banner on the Developer dashboard when something is pending) applies pending database updates from the browser, the same as `php bin/migrate.php`, and reports any failure without recording it as done. It stays reachable for the developer even when the rest of the app shows "Update in progress". The billing database changes are in migration 054 (053 stays as first released) and are also created on demand, so the "bills the other tenants" setting saves on a server that was updated before 054 existed.
- **Session-expired warning.** When you are signed out (session ended, or you signed out in another tab), clicking a menu item or link now shows a "Your session has ended" box with Sign in again, instead of a page that hangs. The check is a read-only ping that does not extend the session.
- **My Plan & Billing.** The plan badge in the top bar (and Settings, My Plan & Billing) opens the tenant's plan, status and renewal date, invoices from Nuvis Technologies, payments received and the outstanding balance. Each invoice can be viewed and printed with its payment status.
- **Tenant billing runs through the owner company's books.** Tick "This company bills the other tenants" on your own company (Tenants). Developer, Tenant Invoices then raises an ordinary sales invoice in that company for any customer tenant (created as a linked customer on first use): receivable, sales and tax journals, Sales list, Customer Statements and reports all pick it up. Payments are ordinary receipts in the owner's books into a chosen bank or cash account; unpaid invoices are cancelled with a reversal. Each invoice is tagged with its product (ERPX, MedcareX, FlipEx, other) and the page shows revenue by product. Tenants see their own invoices, payments and status read live from those books. Ticking "Raise an invoice for this tenant after saving" on a new tenant opens the form for it. Migration 053 adds the owner flag, customer link and product tag.
- **Breadcrumbs no longer link to pages that do not exist.** A folder without a page of its own (Billing, Developer, Settings, Tax) shows as plain text, so clicking it cannot land on "Page not found"; Billing now has a page.
- **Clone an invoice.** A Clone button on the invoice page and in the invoice list opens a new invoice with the same customer, lines, discount, tax setting, reference and notes. The number is new, the issue date is today and the due date keeps the original terms. Nothing is saved until you press Save.
- **Company profile: more details and a live preview.** Tax (TIN) and VAT registration numbers, website and "how to pay" bank details can now be set. They print in the document header and on invoices ("How to pay"), and a preview beside the form shows how the letterhead will look. The logo can be dragged in and previews before saving, and a completeness bar shows what is still missing.
- **Items can be services.** The Track inventory, Sell and Purchase options on an item are now saved (the full item form has them too).

### Fixed
- **A service added from an invoice was still counted as stock.** The Track inventory tick in the New item pop-up was never saved, so every item was treated as stock and showed 0.00 pcs with a Low Stock warning. Items without Track inventory are now services: no stock quantity, no low-stock warning, no stock check when you sell them, no stock movement on purchase or adjustment, and they are left out of the inventory valuation and reorder reports. Items that are not marked Sell stay off sales forms, and items not marked Purchase stay off purchase forms. Existing items stay as stock; open one and untick Track inventory to make it a service (its stock must be zero first).

### Removed
- **Modules Manager (Settings).** It saved company-wide switches that nothing in the app read, so it did nothing, and it duplicated the module assignment each company already has on the Tenants page. The read-only Modules & Features page stays.

## [Unreleased] - 2026-11-15 (3)

### Fixed
- **Purchase forms: pressing Enter on an empty search no longer opens "Create new".** The "+ Add new vendor" and "+ Create new item" entries now sit at the end of the list. The admin sign-in page also stops requesting two script files from a wrong path (a harmless 404 on every visit).
- **Delivery notes print "Delivered by" automatically.** The name is the login username of the user who created the delivery note, on both the printout and the PDF (blank line if unknown).
- **Customer portal sign-in/activation pages had an invisible title and no logo.** The title was white on the white card; both pages now show the company logo, a dark "Customer Portal" title and the company name.
- **Portal menu invisible on narrow screens.** The header bar stayed at a fixed height, so the opened hamburger menu (account name, Log Out) spilled out as white text on the light page. The bar now grows to fit.
- **Customer portal dashboard sent visitors to the staff login.** The staff-session guard exempted `/portal/<page>.php` but not the folder address `/portal/` that login and the brand link use, so the portal menu and Log Out seemed dead. The folder address is now exempt too.

## [Unreleased] - 2026-11-16 (2)

### Added
- **Download a purchase order as a PDF.** A Download PDF button on the purchase order page and in the purchase order list produces a PDF with your company logo, name and contact details in the header, the vendor, the lines, totals and notes. If no logo is set it simply leaves the logo out. It is built on the fly and only for your own company's orders.
- **Purchase forms: add a vendor or item without leaving the page.** On purchase orders, vendor bills and supplier payments the vendor box is now a search-and-add combo, and each line uses a single item combo (pick from the catalogue, create a new item, or type a one-off item) instead of a dropdown plus a name box. New vendors and items are saved to your company and appear in the lists straight away with no refresh. The vendor and item codes number themselves, and purchase orders and bills now refuse products or purchase orders that belong to another company.
- **Forgot password link on the customer sign-in page.** Customers enter their email and are sent a one-hour link to choose a new password. The reply is the same whether or not the email has an account, only active portal accounts get a link, each link works once, and requests and resets are rate-limited and recorded in the portal activity log. Resetting does not sign the customer in.

### Changed
- **Portals show the NuvisERPX logo when the company has none.** The customer and employee portals (sign-in, activation, headers, invoice view) show the company's own logo, and fall back to the NuvisERPX logo instead of a generic placeholder or nothing. The portal headers now show the logo too.

### Fixed
- **Invisible text on the portal sign-in/activation cards.** The sign-in message, activation alerts and the "Back to Login" line were white on the white card.
## [Unreleased] - 2026-11-16

### Added
- **Email the signed delivery note to the customer.** Once a delivery note is signed, an "Email to customer" button sends it (with a PDF copy showing the receiver's name and signature) to the customer's registered email, which can be changed before sending. A PDF download button is added too, and the note shows when and to whom it was last emailed. Migration 050 records that.
- **Real PDF download in the customer portal.** The portal's PDF buttons now download a server-built invoice PDF (company letterhead, colours, tax lines), instead of opening the browser's print dialog. A customer can only fetch their own issued invoices (never drafts or cancelled); nothing is stored on the server.
- **Digital signing on delivery notes.** On a delivery note, staff type the receiver's name and capture their signature on a signature pad (finger, stylus or mouse). The signed name, date and signature replace the blank lines on the printout, and the delivery note list shows a SIGNED badge. A signature is locked once saved; cancelled notes cannot be signed. Migration 049 adds the columns.

## [Unreleased] - 2026-11-15 (2)

### Fixed
- **Portal activation page warning.** It read a non-existent `users.name` column; it now shows the company name read-only.
- **Payslip page deprecations.** A missing pay date or brand field no longer raises PHP 8.5 messages, and an unknown payslip answers 404.
- **Draft invoices were counted in the ledger.** Saving an invoice as a draft posted its journal, so the Trial Balance, Balance Sheet and Profit & Loss included receivables and revenue for invoices that had not been issued (the Dashboard already left them out). A draft invoice now saves a draft journal; issuing it makes it count. Migration 048 repairs existing draft invoices (journals in a closed period are left alone).
- **New installs started with a wrong chart of accounts.** The installer left ~50 untyped demo accounts (Cash, Accounts Receivable, Accounts Payable...) labelled "Expense", so a new company had no asset, liability or income accounts and could not set Default Accounts or invoice. The installer now sets up the standard chart for a new company. It never replaces a chart that has any journal, invoice, payment or default account.

## [Unreleased] - 2026-11-15

### Fixed
- **Backups were being discarded on any real database.** The check that a database dump is intact quit early and, with `pipefail`, reported every dump larger than about 64 KB as damaged, so `bin/backup.php` failed. The check now reads the whole dump. Test uses a 2 MB dump.
- **Customer Portal invitation emails linked to the sign-in page**, which ignored the token, so customers could not activate their account. The link now opens the activation page, and old links are forwarded there.
- **Customer Portal showed draft and cancelled invoices and payments** (draft invoices as "Unpaid"), and the balance counted them. Customers now see issued invoices and posted payments only; Balance Due is the sum of open invoice balances (credit notes included). Amounts show the company currency instead of a hard-coded `$`.
- Customer Portal: revoking a portal user or deleting the customer now ends a signed-in session at once; activation is rate-limited, signs in with a fresh session id, and needs a password of 8+ characters with a letter and a number. Invitation tokens are stored hashed (invitations already sent keep working until they expire). An email address containing an apostrophe no longer breaks sending an invitation.
- Proposal signing page: a stored script injection through the signature field. Only a PNG signature image is accepted and it is escaped on display; signer name and email are validated.
- Web server: directory listings are off and `tests/` and `database/` are not served. The installer's session cookie is HttpOnly. Expense Reports no longer logs a PHP warning when no status filter is given.
- Static analysis (PHPStan) is green again on `main`.

## [Unreleased] - 2026-11-14

### Added
- Employee Portal sign-in: company logo, a readable "Employee Portal" title (it was only visible on hover) and a "Back to main portal" link.
- Employee Portal: employees can change their own password (Change Password in the menu). It asks for the current password, applies the usual password rules, and wrong guesses count towards the sign-in lock-out.
- Employee Portal: My Payslips now shows the same payslip as payroll (company logo, year-to-date, leave balances,
  employer contributions). My Leave has Balances / New Request / View Requests / Calendar tabs; the request form checks
  the balance, working days, public holidays and overlaps live and will not submit a request that cannot be granted, and
  a calendar shows your pending and approved leave and public holidays and can be used to pick dates.
- Leave requests can carry one attachment (e.g. a sick-leave medical certificate): PDF, JPG or PNG up to 2 MB, photos
  are shrunk to 1600 px, stored privately in uploads/leave_docs/ (not web-accessible) and shown to HR and the approver.
  The file is deleted when the request is cancelled or deleted, to save server space. Migration 044.
- Employee Portal v2: a side menu (Home, My Leave, My Payslips, My Details) that works on phones. Home shows leave balances
  and the latest payslip. Employees apply for leave, see balances and request history, and cancel pending requests
  (same rules as staff entry: balance check, half days, public holidays). My Details is read-only. Employees are emailed
  when a leave request is approved or rejected. Company and employee come only from the portal sign-in, and access
  revoked by HR takes effect immediately, even for a signed-in employee.

### Fixed
- Employee Portal My Leave: the live check and Submit now always answer cleanly; an unexpected server error shows its status and a short detail instead of a generic message.
- Employee Portal pages looked unstyled after an update because the browser kept an old stylesheet for the rest of the day; the CSS and script are now versioned by file change. My Leave tabs, form and calendar spacing polished.
- Employee Portal pages returned HTTP 500: the leave queries bound read-only properties by reference, which PHP rejects.
- Employee and customer portal pages no longer redirect to the staff login: the staff session check ran on every portal
  page, so employees were sent to the main login after setting their password, and a signed-in admin was bounced away
  from the portal sign-in page.
- Employees were confused about where to sign in: the staff login page now links to the Employee Portal sign-in, and the
  invitation email gives the portal sign-in address.
- Employee portal: the sign-in username (the employee's email address) is now shown on the set-password page and the
  sign-in page, included in the invitation email, and added to the "email could not be sent" message HR sees.
- Dashboard on phones: the header (date range, Customize, New invoice) and dashboard tabs no longer stretch the page
  wider than the screen, so the greeting no longer runs under the profile picture and nothing is cut off at the right.
- Employee portal invitations were never emailed: the code skipped sending when the mail class was not loaded. It now
  always attempts the send. The customer portal invitation had a wrong file path for the same class and is fixed too.
- When an invitation email cannot be sent, HR now gets the sign-up link in a copyable box (with a Copy button) and the
  username, instead of a browser popup that could not be copied from.

### Security
- Tenant isolation: the payments API verifies an invoice belongs to the API
  key's company before allocating against it; by-id API follow-up queries
  carry the tenant clause; a signed-in user with no home company is denied
  instead of falling back to tenant 1; super-admin company switches and all
  logins (with IP, super tier flagged) are audited; a ratchet test fails CI
  if any file gains a tenant-unscoped query on a core business table.
- CSRF verification added to the remaining user endpoints (client save, own
  password change); every state-changing endpoint now verifies the token.
- Database error details (`mysqli::$error`) no longer reach the browser from
  any endpoint; they are logged server-side (Developer > Error Logs) and
  responses carry a plain message (`App\Support\Db`).
- Remaining interpolated integer lists in bulk payroll-approval and
  credit-note queries are now cast per id.
- Hardened session cookies: secure-only on HTTPS (proxy-aware), strict mode,
  4-hour idle lifetime.

### Added
- Invoices can be viewed or downloaded as a PDF (View PDF / Download on the invoice page, View PDF in the list),
  and the invoice email now carries the PDF as an attachment. PDFs are built in memory and are never stored on the
  server. Shared PDF layout code now lives in `src/Support/PdfDoc.php`.
- **Statement PDFs and "Last emailed"**: Customer Statements can be viewed or downloaded as a PDF,
  and every emailed statement carries a PDF copy. PDFs are built in memory and streamed or
  attached, then discarded: they are never stored on the server (a test fails the build if any
  code writes a PDF to disk). The list shows when each customer was last emailed, and "Email all"
  warns how many were already emailed in the last 7 days. Emails now support in-memory
  attachments (5 MB cap). Bundles FPDF 1.9 (`libs/fpdf`, Helvetica only).
- **Customer Statements report**: Reports > Customer Statements lists every customer with unpaid
  invoices, with a printable per-customer statement (invoices, balances, age). Email a statement to
  one customer (address editable before sending) or to everyone who has an email address, with an
  optional message. Sent through the company's own email settings and recorded in its email log;
  customers without an address are listed, not skipped silently.
- **Phone-friendly lists, the rest (UX polish, slice 6)**: Payments, Purchase Orders, Vendor Bills,
  Bank Reconciliation, Attendance, Leaves, Stock Adjustments, Roles, Tenants, API Keys and Webhooks
  lists use the stacked-card layout below 768px. (Workflows is left as-is: its "Actions" count
  column would be mistaken for the row-action menu.)
- **Invoice form save bar (UX polish, slice 5)**: on phones the Save / Back bar stays pinned
  to the bottom of the screen while the long invoice form scrolls. (The employee and payroll
  forms are modals whose Save button is already pinned, so they are unchanged.)
- **More phone-friendly lists (UX polish, slice 4)**: Sales Orders, Parties, Products,
  Employees and Payroll lists now use the stacked-card layout below 768px.
- **Invoices list (UX polish, slice 3)**: friendly empty state with a Create button, invoice
  numbers link to the invoice, and unpaid/partially paid invoices past their due date show
  "N days overdue" under the due date. (The Dashboard already had phone-tuned controls, so
  it is unchanged.)
- **Phone-friendly lists (UX polish, slice 1)**: tables marked `data-nv-cards` turn into
  stacked, labelled cards below 768px (desktop unchanged); list-page action buttons are
  full-width touch targets on phones. Piloted on the Invoices list. See
  `docs/superpowers/specs/2026-11-14-ux-polish-design.md`.
- **Quick jump (UX polish, slice 2)**: a search icon in the top bar (and Ctrl/Cmd+K) opens an
  overlay that jumps to any menu page or "Create new" action. It reads the already
  permission-filtered menu, so it never lists a page the user cannot open; works on phones
  without opening the side drawer.
- **PHPStan CI now meaningful**: analysis scans `classes/` and a bootstrap
  defines runtime constants, cutting 784 false positives to 77 recorded in
  `phpstan-baseline.neon`; the job now fails only on new findings.
- **Annual gross salary**: employee pay is captured as an annual gross
  figure; fortnightly, weekly and monthly basics derive from it
  automatically at run time (26/52/12 periods) and re-derive when the
  run's frequency changes. Existing monthly figures migrated (x12).
- **Fiji-standard payslip**: named FNPF/P.A.Y.E./SRT deductions with tax
  code, year-to-date balances, FNPF superannuation (employee + employer),
  leave balances, employer levies by name, net pay in words, company logo.
- **Per-tenant branding**: each company sets its own name, contact details
  and logo (Settings > Company Profile), carried on its invoices, receipts,
  payslips and customer emails. The platform's own branding (System
  Information) is developer-only and is never printed on tenant documents.
- **Per-tenant company email (SMTP)**: each company can send its customer
  notifications from its own email account (Settings > Company Email), with
  the system SMTP as fallback. Passwords are encrypted at rest (set APP_KEY
  in .env for a dedicated key); SMTP server replies are now verified, and a
  per-tenant email log records every send - recipient, transport, sent or
  failed with the exact server error - with a Send Test Email button.
- Continuous integration (GitHub Actions): repo-wide `php -l`, the full test
  suite under a PHPUnit bridge, and PHPStan level 5 on `src/` (blocking for new findings; existing ones are baselined).

## 2026-11-13

### Added
- **Module system**: full dependency graph between tenant modules, wired per
  company; activation pulls requirements in, deactivation switches dependents
  off, and switches now apply to every user tier. Read-only "Modules &
  Features" page for tenants. (PRs #202)
- **Email registration & verification**: users register an email, receive a
  welcome/verification link (48h, hashed token), state visible on My Account,
  user form and user list, with resend. Public `verify_email.php` endpoint.
  (PRs #203-#205)
- **In-app User Guide** covering every module and all navigation pages, with
  a contextual "?" helper on each page. (PRs #206, #208-#210)
- **Developer Guide** under the Developer tab: architecture, security
  conventions, tenancy/modules, migrations, add-a-feature checklist, UI
  layer, email, diagnostics, testing and deployment. (PR #207)
- Outgoing mail carries Message-ID and Reply-To headers. (PR #205)

### Fixed
- Chart gap-fill also retypes standard accounts stuck on the legacy default
  type "Expense", so Accounts Receivable appears under Default Accounts.
  (PR #201)
- Quick-added products appear immediately in invoice and order lines
  (save_product now returns the id). Sales/purchase orders use the same
  merged item combobox as invoices. (PR #211)

## 2026-11-12 and earlier (highlights)

- Ticket SLAs and CRM contacts; side-nav scrolling; list-page UI (breadcrumbs,
  summary cards, filters); invoice item combobox; audit trail fixes with Fiji
  timestamps; PHP/JS error logs under Developer; table alignment; login page
  redesign with version stamp; dashboard query fix.
- Security hardening round 1 (CSRF on Master dispatch, central permission
  gates) and the structural shrink of Master.php / DBConnection.php into
  `src/Services` and focused modules (PRs #177-#200).
- Full history: `git log` and the merged pull requests on GitHub.
