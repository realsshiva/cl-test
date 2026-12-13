# CakeLab

CakeLab is a bakery management system for **The Dessert Shop by Grace** (Hidden Garden, Vigan City). It is made of four connected systems that share one database:

| System | What it is for | Who uses it |
| --- | --- | --- |
| **Inventory** | Ingredients, recipes and costing, production, finished goods, dispatch to the selling points | Owner, admins, bakers |
| **POS (Point of Sale)** | The café / retail stall counter: sales, discounts, shifts, X and Z reports | Owner, retail managers, retail cashiers |
| **Kiosk** | A self-service ordering screen for whole cakes (ready-made or designed in the Cake Builder) plus the cashier counter that takes the payment | Customers, bakeshop cashiers, owner |
| **Sales** | Revenue dashboard, sales reports and transaction history across both selling channels | Owner, admins |

It is a plain PHP and MySQL application that runs on XAMPP. There is no framework, no build step and no package manager: every page is a `.php` file you can open and read.

A click-by-click guide for people using the system (with screenshots) is in [docs/CakeLab-Systems-Walkthrough.docx](docs/CakeLab-Systems-Walkthrough.docx). This README is the technical reference.

## Contents

1. [How the systems work together](#1-how-the-systems-work-together)
2. [Technology](#2-technology)
3. [Getting started](#3-getting-started)
4. [Project structure](#4-project-structure)
5. [Back end](#5-back-end)
6. [Front end](#6-front-end)
7. [Database](#7-database)
8. [Inventory system](#8-inventory-system)
9. [POS system](#9-pos-system)
10. [Kiosk system](#10-kiosk-system)
11. [Sales system](#11-sales-system)
12. [Sample data](#12-sample-data)
13. [Security notes and known limitations](#13-security-notes-and-known-limitations)
14. [Other versions of this project](#14-other-versions-of-this-project)
15. [Credits and licences](#15-credits-and-licences)

---

## 1. How the systems work together

The bakeshop (the kitchen, "Bakeshop-Annex") makes the products. Two selling points receive them: the café / retail stall ("PoS-Retail") and the cake kiosk ("PoS-Kiosk"). Sales reads what both of them sold.

```mermaid
flowchart LR
    subgraph INV["Inventory (invtest/)"]
        A["Ingredients<br/>stock in"] --> B["Recipes<br/>FIFO cost"]
        B --> C["Production<br/>plan, queue, log"]
        C --> D["Finished goods"]
        D --> E["Dispatch<br/>(Pending)"]
    end
    E -- "For Retail<br/>channel POS-Retail" --> F
    E -- "For Kiosk Order<br/>channel POS-Kiosk" --> J
    subgraph POS["POS (postest/)"]
        F["Supply: receive dispatch"] --> G["Product stock"]
        G --> H["Counter sale"]
        H --> I["X report per shift<br/>Z report per day"]
    end
    subgraph KIOSK["Kiosk (kiosktest/)"]
        K["Customer orders<br/>on the kiosk"] --> L["Counter: payment"]
        L --> M["Order Pending"]
        J["Dispatch Receiving"] --> N["Kiosk cake stock"]
        N --> M
        M --> O["Finish order<br/>(Completed)"]
    end
    H --> S
    L --> S
    subgraph SALES["Sales (salestest/)"]
        S["Dashboard, reports,<br/>transaction history"]
    end
```

The life of a product, step by step:

1. **Stock in.** An admin records an ingredient delivery (brand, quantity, total price paid, expiry date).
2. **Recipe and cost.** Each recipe size lists its ingredients. Its cost is worked out from the oldest unexpired ingredient batches (FIFO).
3. **Production.** A baker plans a batch, confirms it in the queue when there is enough stock, and logs how many units came out well and how many were lost. Logging deducts the ingredients and creates finished goods.
4. **Dispatch.** An admin sends finished goods "For Retail" or "For Kiosk Order". The dispatch stays *Pending* until the receiving side accepts it.
5. **Receiving.** The café (POS) or the kiosk counter confirms the quantity that arrived. Only then does the stock leave Inventory and appear at the selling point.
6. **Selling.**
   - At the café, the cashier rings up the sale at the Counter and the receipt prints.
   - At the kiosk, the customer orders on the touch screen and gets a ticket number, pays the kiosk cashier, and the order waits in Order Pending until the cake is in stock and handed over.
7. **Closing.** Cashiers count the drawer at log-out. The café prints an X report per shift and a Z report per day; the kiosk keeps one Z report per day.
8. **Reporting.** Sales shows revenue from both channels.

---

## 2. Technology

| Layer | What is used |
| --- | --- |
| Language | PHP 8.2 (developed on 8.2.12) |
| Web server | Apache 2.4 (XAMPP) |
| Database | MariaDB 10.4 (XAMPP's "MySQL"), InnoDB tables, accessed with `mysqli` and prepared statements |
| Front end | Server-rendered HTML, plain CSS, vanilla JavaScript written inline in each page. No framework, no bundler, no CDN |
| Fonts | Inter (text) and Baloo (titles), self-hosted in `assets/fonts/` |
| Icons | Inline SVG drawn by `clIcon()`; the Cake Builder also uses a locally vendored copy of Bootstrap Icons |
| Third-party code | Only inside the Cake Builder page: a local copy of Bootstrap's CSS and Bootstrap Icons in `kiosktest/assets/builder/vendor/` (no Bootstrap JavaScript) |
| Printing | Browser printing of 58 mm receipt pages (`window.print()` from a hidden frame) |

PHP extensions the code needs: `mysqli`, `mbstring`, `fileinfo` and `json`. XAMPP enables all of them by default.

Everything is served from the local machine. The application makes no requests to outside services.

---

## 3. Getting started

### Requirements

- XAMPP with PHP 8.2 and MariaDB 10.4 (other versions close to these should work; these are the ones the project was built and tested on).
- The project folder must be named **`cl-test`** and sit directly in `htdocs`. Every link in the pages starts with `/cl-test/`, so another folder name will break navigation.

### Steps

1. Clone or copy the repository to `C:\xampp\htdocs\cl-test` (adjust the drive to where XAMPP is installed).

   ```
   cd C:\xampp\htdocs
   git clone https://github.com/realsshiva/cl-test.git
   ```

2. Start **Apache** and **MySQL** from the XAMPP control panel.

3. Create the database and import the backup. The database name must be `cl-inv_test`.

   In Command Prompt, from the project folder:

   ```
   C:\xampp\mysql\bin\mysqladmin -u root create cl-inv_test
   C:\xampp\mysql\bin\mysql -u root cl-inv_test < invtest\sql\cl-inv_test_final.sql
   ```

   phpMyAdmin works too: create an empty database named `cl-inv_test`, then use **Import** with `invtest/sql/cl-inv_test_final.sql`. The file already contains every migration and the sample data, so nothing else has to be run. A correct import gives 46 tables.

4. Set PHP's time zone to the bakery's. In `php.ini`:

   ```
   date.timezone = Asia/Manila
   ```

   Restart Apache afterwards. Business dates come from the database clock and printed times from PHP, so both should be on Philippine time.

5. Open the system you want:

   | System | Address |
   | --- | --- |
   | Inventory | `http://localhost/cl-test/invtest/` |
   | POS | `http://localhost/cl-test/postest/plogin.php` |
   | Sales | `http://localhost/cl-test/salestest/` |
   | Kiosk, customer screen | `http://localhost/cl-test/kiosktest/landing.php` |
   | Kiosk, staff sign-in | `http://localhost/cl-test/kiosktest/custom/login.php` |

The database connection is in [invtest/db.php](invtest/db.php): host `127.0.0.1`, user `root`, empty password, database `cl-inv_test`. These are XAMPP's defaults. All four systems use this one file, so change it there if your MySQL login is different.

### Accounts

The imported database has 12 sample accounts. Their passwords are stored only as hashes and are **not** published in this repository.

| Role | Accounts in the sample data | Signs in to |
| --- | --- | --- |
| `owner` | 1 | All four systems |
| `admin` | 2 | Inventory and Sales |
| `Retail Manager` | 2 | POS |
| `Retail Cashier` | 3 | POS |
| `Bakeshop Cashier` | 4 | Kiosk counter |
| Baker | no account | Inventory, through the **Baker** button (no password) |

To get in on a fresh copy:

- **Ask the project owner** for the sample passwords, or
- **Make your own accounts** with the two set-up pages. They only answer when opened on the same computer (`localhost`) and are not linked from any menu:
  - `http://localhost/cl-test/invtest/temporary.php` creates an `admin` account (and the `owner`, but only when the database has none).
  - `http://localhost/cl-test/postest/ptemp.php` creates `Retail Cashier` and `Retail Manager` accounts.
- **Or set a password yourself** on your own local copy. Make a hash and write it to the account:

  ```
  C:\xampp\php\php -r "echo password_hash('your-new-password', PASSWORD_DEFAULT);"
  ```

  ```sql
  UPDATE `m15-user_account` SET `ua-passwordHash` = '<the hash>' WHERE `ua-username` = '<username>';
  ```

Once you are signed in as the owner, each system's **Account Management** page creates the other accounts: admins (Inventory or Sales), retail managers and cashiers (POS), bakeshop cashiers (Kiosk).

### Updating an older database

`invtest/sql/cl-inv_test_final.sql` is always the complete, current database. If you have an older copy with data you want to keep, run the migration files instead. All of them can be run more than once safely.

| Order | File | What it adds |
| --- | --- | --- |
| 1 | `postest/migrations/20261209_pos_part2_transaction_tables.sql` | The current POS sales tables (`…transaction_master2`, `…order_items2`) with SC / PWD discount types |
| 2 | `kiosktest/migrations/20261209_kiosk_build.sql` | Kiosk columns: stock expiry, custom cake prices, client details |
| 3 | `kiosktest/migrations/20261209_kiosk_cake_builder.sql` | `cca-Design`, the saved Cake Builder design |
| 4 | `kiosktest/migrations/20261209_kiosk_round_cakes.sql` | Round cakes grouped by tier count (`ccf-ShownIn`) |
| 5 | `invtest/migrations/20261209_sample_inventory_data.sql` | Sample ingredients, stock and recipe formulas |
| 6 | `invtest/migrations/20261209_recipe_photos.sql` | Recipe photo paths |
| 7 | `postest/migrations/20261209_cafe_menu.sql` | Café menu: slices, café items, product photos, sample kiosk cashiers |
| 8 | `postest/migrations/20261209_whole_cakes.sql` | Whole cakes at the café and slices cut from them |
| 9 | `invtest/migrations/20261213_custom_cake_formulas.sql` | Sample formulas for every Custom Cake size |
| 10 | `invtest/migrations/20261213_ingredient_price_review.sql` | Reviewed prices for four ingredients |

After a migration that changes ingredients or formulas, refresh the stored recipe costs from the command line:

```
C:\xampp\php\php invtest\migrations\refresh_recipe_costs.php [recipe-Id prefix] [--as-of=YYYY-MM-DD]
```

---

## 4. Project structure

```
cl-test/
├── README.md
├── docs/
│   └── CakeLab-Systems-Walkthrough.docx   user walkthrough with screenshots
├── assets/                     shared by every system
│   ├── staff.php               page head, header + sidebar, icons, sign-in parts
│   ├── brand_head.php          favicons and fonts for the kiosk customer pages
│   ├── photo.php               clPhotoUrl(): safe URL for a product or recipe photo
│   ├── css/
│   │   ├── staff.css           the staff design system (cl-* components)
│   │   ├── fonts.css           @font-face rules
│   │   └── cakelab.css         older Bootstrap skin, still used by the Cake Builder
│   ├── fonts/                  Inter, Baloo (SIL Open Font License)
│   ├── icons/, logos/, favicon/
│   └── img/
│       ├── recipes/            recipe photos + CREDITS.md
│       └── products/           café product photos + CREDITS.md
├── invtest/                    INVENTORY
│   ├── db.php                  the one database connection
│   ├── auth.php                session, role guards, CSRF token (also used by Sales)
│   ├── nav.php                 sidebar menu
│   ├── invlogin.php, logout.php, myacc.php, accmgmt.php, temporary.php
│   ├── dashboard.php
│   ├── category.php → item.php → master.php          raw ingredients
│   ├── rcategory.php → ritem.php → rmaster.php       recipes
│   ├── prodform.php → prodqueue.php → prodlog.php    production
│   ├── finishg.php, dispatchlog.php                  finished goods, dispatch
│   ├── waste.php, history.php, history_log.php       records
│   ├── migrations/             SQL migrations + refresh_recipe_costs.php
│   └── sql/cl-inv_test_final.sql                     full database backup
├── postest/                    POS
│   ├── pos_auth.php            session, role guards, manager check
│   ├── pos_shift_helpers.php, pos_zreport_helpers.php, product_stock_helpers.php
│   ├── pos_nav.php             sidebar, profile and end-of-shift dialogs
│   ├── plogin.php, opening_cash.php, pos_logout.php, pos_profile.php
│   ├── counter.php             the sales screen
│   ├── complete_counter_transaction.php              JSON: saves a sale
│   ├── pvoid.php                                     JSON: voids
│   ├── receipt.php, receipt_body.php, xreceipt.php, zreceipt.php
│   ├── supply.php   (tabs: incoming.php, inventory.php → pcat.php)
│   ├── records.php  (tabs: transaction.php, dprecords.php, pos_waste.php,
│   │                       shifts.php → pxreport.php / pzreport.php, voidrecord.php)
│   ├── settings.php → pcat.php → pmaster.php, pinfo.php
│   ├── paccmgmt.php, ptemp.php
│   └── migrations/
├── kiosktest/                  KIOSK
│   ├── landing.php, 4cards.php, cart.php, ticket.php, reset.php   customer pages
│   ├── standard/               ready-made cakes: scitem.php, scinfo.php (+ scstock.php)
│   ├── custom/
│   │   ├── custom.php, coptions.php, cphoto.php, cpreview.php     Cake Builder
│   │   └── login.php, kopening.php, klogout.php, kmaster.php, kvoid.php,
│   │       zmaster.php, citem.php, kaccmgmt.php, cproductstock.php   staff pages
│   ├── posk/                   kcounter.php, kreceipt.php, krecords.php
│   ├── kiosk_auth.php          staff helpers: sign-in, shifts, orders, stock, voids
│   ├── kiosk_nav.php, kdispatchreceiver.php, kinventory.php, kstock_view.php
│   ├── assets/                 kiosk.css, kstaff.css, idle.js, kprint.js
│   │   └── builder/            cakebuilder.js, cakedraw.js, cake-renders/ (2,027 layers)
│   ├── uploads/cake-photos/    customer photos for "photo on the cake"
│   └── migrations/
└── salestest/                  SALES
    ├── slogin.php, snav.php, accmgmt.php
    ├── dashboard.php, sreport.php
    ├── thistory.php (tabs: tretail.php, tkiosk.php)
    ├── kiosk_sales.php         shared SQL that defines a kiosk sale
    └── sreceipt.php            reprints a POS receipt
```

A note on the kiosk folders: the names come from the first version of the system and no longer describe what is inside. Staff pages live in `custom/` and `posk/` next to customer pages.

---

## 5. Back end

### 5.1 Page pattern

Each `.php` file is a whole page (a "page controller"). From top to bottom a page:

1. includes the system's auth file, which starts the session and opens the database connection;
2. calls a guard such as `invtestRequireStaff()` that redirects or stops with 403 if the visitor may not be there;
3. handles a `POST` if there is one: checks the CSRF token, validates the input, runs the SQL in a transaction, then redirects back with `?message=…` (Post/Redirect/Get);
4. runs the `SELECT`s for what it shows;
5. prints the HTML, starting with the shared head and sidebar.

There is no router, template engine or ORM. Shared logic lives in a few helper files:

| File | What it holds |
| --- | --- |
| [invtest/db.php](invtest/db.php) | The `mysqli` connection (`$conn`) every system uses |
| [invtest/auth.php](invtest/auth.php) | Inventory and Sales: `invtestRequireLogin()`, `invtestRequireStaff()`, `invtestRequireOwner()`, `invtestCsrfToken()`, `invtestEscape()`, recipe photo helpers |
| [invtest/history_log.php](invtest/history_log.php) | `recordHistory()`: writes one row to the Inventory history |
| [postest/pos_auth.php](postest/pos_auth.php) | POS: `posRequireLogin()`, `posRequireOwner()`, `posStartSession()`, `posCsrfToken()`, `posManagerAccountId()` (checks a manager's username and password) |
| [postest/pos_shift_helpers.php](postest/pos_shift_helpers.php) | Shift limits, `posRequireActiveShift()`, `posGetShiftReport()` (the X report figures) |
| [postest/pos_zreport_helpers.php](postest/pos_zreport_helpers.php) | Daily Z report: readiness check, `posGetOrCreateDailyZReport()` |
| [postest/product_stock_helpers.php](postest/product_stock_helpers.php) | Expired-stock write-off, cutting whole cakes into slices |
| [kiosktest/kiosk_auth.php](kiosktest/kiosk_auth.php) | Kiosk staff side: guards, CSRF, money in cents, shifts and Z figures, order lines, stock check and deduction, voids, finishing an order, paging and timeframe helpers |
| [kiosktest/custom/coptions.php](kiosktest/custom/coptions.php) | Cake Builder option lists and the server-side validation of a design |
| [salestest/kiosk_sales.php](salestest/kiosk_sales.php) | Two SQL fragments that define what counts as a kiosk sale |
| [assets/staff.php](assets/staff.php) | Page head, header, sidebar, icons (see [Front end](#6-front-end)) |

### 5.2 Sign-in, sessions and roles

All four systems share one PHP session (one cookie) but keep their own keys in it:

| System | Session keys | Sign-in page |
| --- | --- | --- |
| Inventory and Sales | `invtest_user_id`, `invtest_user_name`, `invtest_user_role`, `invtest_csrf_token` | `invtest/invlogin.php`, `salestest/slogin.php` |
| POS | `pos_user_id`, `pos_user_name`, `pos_user_username`, `pos_user_role`, `pos_csrf_token`, `pos_shift_id` | `postest/plogin.php` |
| Kiosk staff | `kiosk_user_id`, `kiosk_user_name`, `kiosk_user_username`, `kiosk_user_role`, `kiosk_staff_csrf`, `kiosk_shift_id` | `kiosktest/custom/login.php` |
| Kiosk customer | `kiosk_cart`, `kiosk_cart_csrf` | none (no sign-in) |

How it behaves:

- Accounts are rows in `m15-user_account`. Passwords are stored with `password_hash()` and checked with `password_verify()`. New passwords need at least 8 characters.
- On sign-in the session id is regenerated. On **every** request the guard re-reads the account, so deactivating an account or changing its role signs that person out on their next click.
- The **owner** signs in once: a POS or Kiosk sign-in also fills the Inventory keys, and the kiosk admits an owner who is already signed in elsewhere. The header's system switcher relies on this.
- Inventory and Sales share their keys, so an admin signed in to one is signed in to the other.
- Signing in as a cashier clears the other systems' keys, so a cashier never inherits someone else's session.
- The **Baker** mode has no account: the Baker button on the Inventory sign-in page sets the role `baker` with no user id.

What each role may do:

| Role | Inventory | POS | Kiosk counter | Sales |
| --- | --- | --- | --- | --- |
| `owner` | Everything, plus admin accounts | View the counter, records, reports, void a sale, manage POS accounts. Cannot ring up sales | Everything except taking payments and opening shifts, plus prices and cashier accounts | Everything, plus admin accounts |
| `admin` | Everything except account management | – | – | Dashboard, reports, history |
| `baker` (no account) | View everything; plan, confirm and log production | – | – | – |
| `Retail Manager` | – | Supply and Records; approves voids and receiving with their password. No counter, no settings | – | – |
| `Retail Cashier` | – | Counter, Supply, Records, Settings, inside an open shift | – | – |
| `Bakeshop Cashier` | – | – | Counter, Order Pending, Supply, Records, Z report, inside an open shift | – |

### 5.3 Forms and data safety

- **SQL.** Every query that includes user input is a prepared statement with bound parameters. Table and column names contain hyphens and dots (for example `` `m11.1-transaction_master2` ``), so they are always written in backticks.
- **Output.** Everything printed into HTML goes through `htmlspecialchars()` (`invtestEscape()`, `posEscape()`, `kioskEscape()`, or a local `e()`).
- **CSRF.** A random token is kept in the session and compared with `hash_equals()` on sign-in, log-out, account pages, every POS and Kiosk form, and the kiosk customer cart. Some Inventory forms do not check one yet (see [section 13](#13-security-notes-and-known-limitations)).
- **Transactions and locking.** Anything that moves stock or money runs inside a database transaction and locks the rows it changes with `SELECT … FOR UPDATE`: checkout, voids, receiving a dispatch, production logging, opening and closing shifts, Z reports. Daily number sequences (invoice numbers, kiosk ticket numbers, shift counts) are protected with MySQL named locks (`GET_LOCK`).
- **Money.** The kiosk and the POS checkout compute in whole centavos (integers) and store decimals.
- **Uploads.** Two places accept a picture, and both check the real file type, size and dimensions, save under a name the server chooses, and store it in a folder whose `.htaccess` turns PHP off and refuses anything that is not an image:
  - a recipe photo (`invtest/rmaster.php`): owner or admin, JPG / PNG / WebP up to 3 MB, saved to `assets/img/recipes/`;
  - a customer's "photo on the cake" (`kiosktest/custom/cphoto.php`): JPEG up to 3 MB and 2048 px, saved to `kiosktest/uploads/cake-photos/`.

### 5.4 JSON endpoints

Most pages post ordinary forms. Four endpoints answer JSON to JavaScript on the page:

| Endpoint | Called by | Purpose |
| --- | --- | --- |
| `postest/complete_counter_transaction.php` | `counter.php` | Saves a sale. Receives the cart, payment and discount details; answers `{message, invoiceNo, updatedStocks}` |
| `postest/pvoid.php` | `counter.php`, `transaction.php` | `GET`: a transaction's items with voided and remaining quantities. `POST`: a pre-checkout or post-checkout void |
| `postest/pos_profile.php` | account menu | A user changes their own name, username or password |
| `kiosktest/custom/cphoto.php` | Cake Builder | Uploads the photo for the top of the cake |

The checkout request looks like this:

```json
{
  "invoiceNo": "OR-20261214-001",
  "paymentMode": "Cash",
  "amountTendered": "1000",
  "referenceNo": "",
  "discountMode": "Shared Bill",
  "discountType": "SC",
  "shared": { "totalPax": 2, "qualifiedPeople": 1 },
  "cart": [
    { "productId": 27, "quantity": 2, "discountedQuantity": 0,
      "assignedDiscounts": [{ "DId": "SC-0412-7781", "DName": "Rosario Dela Paz" }] }
  ],
  "csrfToken": "…"
}
```

The server never trusts prices or totals from the browser: it reads each product's name and price again, recomputes the discount and the amount due, checks the stock, and only then writes.

### 5.5 Dates and business rules that run on page view

- The **business date** of a shift, sale or order is the database's `CURDATE()`. Printed timestamps use PHP's clock. Keep both on Philippine time.
- There are no scheduled jobs. Housekeeping happens when someone opens a page:
  - Inventory writes off expired ingredients and finished goods when an owner or admin opens the **Waste Log**.
  - The POS writes off expired product stock when the **Counter**, **Product Waste** or a product's stock page is opened.
  - Recipe costs are recalculated each time a recipe size is viewed, and saved when the viewer is an owner or admin.

  This means that opening these pages on a later date changes stock, waste and cost figures. That is intended, but worth knowing before you compare numbers against an old backup.

---

## 6. Front end

### 6.1 Staff design system

All staff pages (Inventory, POS, Sales, Kiosk counter) share one look, built from two files:

- [assets/staff.php](assets/staff.php): PHP functions that print the shared parts of a page.
- [assets/css/staff.css](assets/css/staff.css): about 1,300 lines of plain CSS. Its header comment lists every component.

| Function | What it prints |
| --- | --- |
| `clStaffHead('inventory' \| 'pos' \| 'sales' \| 'kiosk')` | Favicons, fonts, `staff.css` and a small `<style>` block with the system's colours. Goes inside `<head>` |
| `clSidebar([...])` | The dark header (logo, live clock, system switcher, account menu) and the left sidebar menu |
| `clIcon('name')` | One of 31 inline SVG line icons |
| `clCrumbs([...])` | A breadcrumb trail for drill-down pages |
| `clLoginLogo()`, `clLoginFooter()`, `clLoginFormScript()` | Parts of the sign-in screens: logo, links to the other systems, show-password button, Caps Lock warning |
| `clFrameAutoHeightScript()` | Makes an embedded page's `<iframe>` grow to its content |
| `clStaffSystemsForRole($role)` | Which systems a role may open; drives the system switcher |

Each system has its own accent and surroundings; cards are always white.

| System | Accent | Header and sidebar | Page background |
| --- | --- | --- | --- |
| Inventory | `#2563eb` blue | `#0f1d36` | `#f2f5fa` |
| POS | `#0f766e` teal | `#0b2622` | `#f1f6f4` |
| Sales | `#7c3aed` violet | `#1c1333` | `#f5f3fa` |
| Kiosk counter | `#d92323` red | `#2b1413` | `#faf5f3` |

A staff page has this skeleton:

```php
<head>
  <?php require_once __DIR__ . '/../assets/staff.php'; clStaffHead('inventory'); ?>
</head>
<body>
  <?php include __DIR__ . '/nav.php'; ?>          <!-- header + sidebar -->
  <main class="cl-main">
    <header class="cl-page-header">
      <div>
        <p class="cl-eyebrow">Records</p>
        <h1 class="cl-title">Waste Log</h1>
        <p class="cl-subtitle">One line on what the page is for.</p>
      </div>
      <div class="cl-page-actions">…buttons…</div>
    </header>
    <section class="cl-card">…</section>
  </main>
</body>
```

Components are CSS classes prefixed `cl-`: `cl-card`, `cl-kpi`, `cl-btn` (`-primary`, `-secondary`, `-danger`…), `cl-field`, `cl-table`, `cl-tag`, `cl-alert`, `cl-tabs`, `cl-pagetabs`, `cl-dialog`, `cl-empty`. Bare elements (`table`, `button`, `input`, `dialog`) get the same look through zero-specificity `:where()` rules, so a page's own class always wins.

Other front-end conventions:

- **Dialogs** are native `<dialog>` elements opened with `showModal()`.
- **JavaScript** is written inline at the bottom of each page. No library is loaded. Numbers are formatted with `Intl.NumberFormat('en-PH')`.
- **Charts** on the Sales dashboard are plain HTML bars sized with percentages; there is no chart library, canvas or SVG.
- **Embedded pages.** Host pages show other pages in tabs through an `<iframe>`: POS Supply and Records, Kiosk Records, Sales Transaction History. An embedded page is opened with `?embedded=1` (or always, in Sales), which adds `class="cl-embedded"` to the body and leaves the header and sidebar out.
- **Cache busting.** Stylesheets and photos are linked with `?v=<file modified time>`, so a browser never shows an old copy after an edit.
- **Responsive.** At 900 px and below the sidebar becomes a horizontal strip under the header; at 640 px grids collapse to one column and tables scroll sideways.
- **Print.** `staff.css` hides the header, sidebar and toolbars when a page is printed.

### 6.2 Kiosk customer screens

The customer side is built for a touch screen and has its own stylesheet, [kiosktest/assets/kiosk.css](kiosktest/assets/kiosk.css), with large tap targets, quantity buttons in place of typing and no hover-only controls. `clBrandHead('kiosk')` from [assets/brand_head.php](assets/brand_head.php) adds only the favicons and fonts.

[kiosktest/assets/idle.js](kiosktest/assets/idle.js) resets an abandoned kiosk: after 90 seconds without a touch it asks "Still there?" and counts down 20 seconds, then clears the cart and returns to the Start screen.

### 6.3 Cake Builder

`kiosktest/custom/custom.php` is the one page that loads third-party CSS (local copies of Bootstrap and Bootstrap Icons). Two scripts do the work:

- [cakebuilder.js](kiosktest/assets/builder/cakebuilder.js): the eight steps, the colour wheel, dragging toppings and the message, undo and redo (80 steps), "Surprise me". The form's own inputs hold the state; a `layout` object (positions and sizes of the pieces) is mirrored into a hidden field as JSON.
- [cakedraw.js](kiosktest/assets/builder/cakedraw.js): draws the cake as an inline SVG. It stacks pre-rendered transparent WebP layers (stand, body, side design, drip, toppings…) from `assets/builder/cake-renders/` and tints the white layers with SVG filters driven by CSS variables, so changing a colour does not reload any image. `manifest.json` in that folder maps each shape, tier count and size to its layers. The same script redraws a saved design on the staff pages.

The 2,027 layer images were rendered in Blender; only the finished layers are in this repository.

### 6.4 Receipts and printing

Receipts, X readings and Z readings are small HTML pages with a print stylesheet for 58 mm paper (`@page { size: 58mm 200mm; margin: 0 }`). After a sale the page loads the receipt into a hidden frame and calls `print()` on it, so the cashier stays on the counter. The kiosk does the same through [kiosktest/assets/kprint.js](kiosktest/assets/kprint.js). The kiosk's Z report prints as an 80 mm slip.

---

## 7. Database

One MariaDB database, `cl-inv_test`, with 46 InnoDB tables. There are no views, triggers or stored procedures; all rules are in PHP.

### 7.1 Naming

- Tables are named `m<number>-<name>`. The number groups related tables (`m11`, `m111` for ingredients; `m14.x` for kiosk orders).
- Columns carry a prefix for their table, then a hyphen: `ing-StockQty`, `tm-InvoiceNo`, `kcm-OrderStatus`.
- A foreign key keeps the name of the column it points to (`recvar-Id` in a production batch points to `recvar-Id` of the recipe size).
- Because of the hyphens and dots, every name must be written in backticks in SQL.

### 7.2 Tables by area

**Accounts and branches**

| Table | Holds |
| --- | --- |
| `m15-user_account` | Every staff account: full name, username, password hash, role, active flag |
| `m18-branch_master` | The two branches: Bakeshop-Annex and RetailStall-HiddenGarden |
| `m18.2-branch_system` | The systems at each branch (Inventory, Sales, PoS-Retail, Kiosk, PoS-Kiosk) |

**Ingredients** (Inventory)

| Table | Holds |
| --- | --- |
| `m1-ingredient_category` | Dry, Dairy, Liquid, Fruit, Topping, Savory |
| `m11-ingredient_master` | One row per ingredient: name, unit, low-stock threshold |
| `m111-ingredient_item` | One row per delivered batch: brand, original and remaining quantity, total price paid, expiry |

**Recipes** (Inventory)

| Table | Holds |
| --- | --- |
| `m2-recipe_category` | Standard Cake, Custom Cake, Viennoiserie, Macaron, Cupcake, Donut, Confection |
| `m22-recipe_master` | One row per recipe: name, category, photo path |
| `m222-recipe_variant3` | One row per recipe **size** (for example "6x2", "Slice"): servings per batch and the stored FIFO cost. This is the table the pages read |
| `m222-recipe_variant2` | An earlier copy of the sizes. The ingredient table's foreign key still points here, so a size must exist in both |
| `m222-recipe_variant` | The first version, 7 rows. Only the Waste Log still joins it |
| `m2222-recipe_ingredient` | The formula: ingredient, unit and quantity needed per size |

**Production, finished goods and records** (Inventory)

| Table | Holds |
| --- | --- |
| `m3-production_batch` | A planned batch: recipe size, quantity, status |
| `m33-production_log` | The result of a batch: good units, lost units, reason, best-before date |
| `m4-finishedgoods_master` | Finished stock from a production log: quantity left, expiry, status |
| `m5-waste_log` | Losses: production errors, expired finished goods, expired ingredients, each with a cost |
| `m6-history` | A log of stock-ins, stock-outs, recipe edits and batch changes |

**Dispatch** (Inventory to the selling points)

| Table | Holds |
| --- | --- |
| `m8-dispatch_log` | One row per dispatch: finished-goods batch, channel (`POS-Retail` or `POS-Kiosk`), quantity sent, quantity received, status |
| `m9-dispatch_record` | The café's receiving record: who received, manager, quantity, expiry |
| `m19-kdispatch_record` | The kiosk's receiving record |

**POS**

| Table | Holds |
| --- | --- |
| `m10-product_category` | Café menu categories, optionally linked to a recipe category |
| `m10.1-product_information` | Products: name, variant, price, photo. A slice names its whole cake (`pti-CutFrom`) and how many slices it gives (`pti-CutYield`) |
| `m10.2-product_stock` | Stock batches at the café: quantity, expiry, and for cut slices the cake they came from |
| `m10.3-product_waste` | Café losses: expired stock and items wasted in a void |
| `m11.1-transaction_master2` | One row per sale: invoice number, gross, discount, amount due, tendered, change, payment mode, status |
| `m11.2-order_items2` | The lines of a sale, including which stock batches they took (`oi-StockAllocations`, JSON) |
| `m12-void_master` | Voided items, before or after checkout, with the approving manager |
| `m16_shift_xmaster` | Cashier shifts: opening cash, expected, counted, variance (the X report) |
| `m17-day_zmaster` | Daily Z reports: previous grand total, the day's net sales, new grand total |
| `m11.1-transaction_master`, `m11.2-order_items` | The first version of the sales tables. Kept as an archive; no page reads them |

**Kiosk catalogue and stock**

| Table | Holds |
| --- | --- |
| `m13-cakefamily_category` | Ready-made cake groups: Classic, Premium, Chicago-Style Cheesecake |
| `m13.2-cakefamily_item` | A ready-made cake: recipe, description, photo |
| `m13.3-cakefamily_variant` | Its sizes: height, width, servings, price |
| `m13.4-cakefamily_stock` | Ready-made cake stock at the kiosk, by batch and expiry |
| `m13.5-custom_cake_family` | Base cakes for the Cake Builder (one card per shape and tier count) |
| `m13.6-custom_cake_variant` | Their sizes and finishes with the price; a size with no price is hidden from customers |
| `m13.7-custom_cake_addition` | One designed cake: colours, sides, toppings, message, and the whole design as JSON (`cca-Design`) |
| `m10.3-kproduct_stock` | Custom base cake stock at the kiosk |

**Kiosk orders**

| Table | Holds |
| --- | --- |
| `m14-kioskcart_master` | An order placed on the kiosk: ticket number, amount, status, client name, contact, address |
| `m14.2-kioskcart_item` | Its ready-made cake lines |
| `m14.6-kcustom_cart_item` | Its custom cake lines (each points to a design in `m13.7`) |
| `m14.3-kiosktransaction_master` | The payment: invoice number, tendered, change, mode, cashier, shift |
| `m14.4-kioskorder_master` | The paid order's place in the Order Pending queue |
| `m14.5-kioskvoid_master` | Voids before and after payment |
| `m17.2-shift_zmaster` | Kiosk cashier shifts with their Z figures and running grand total |

### 7.3 How the main tables connect

```mermaid
flowchart TD
    IC["m1-ingredient_category"] --> IM["m11-ingredient_master"]
    IM --> II["m111-ingredient_item<br/>(batches)"]
    RC["m2-recipe_category"] --> RM["m22-recipe_master"]
    RM --> RV["m222-recipe_variant3<br/>(sizes)"]
    RV --> RI["m2222-recipe_ingredient"]
    IM --> RI
    RV --> PB["m3-production_batch"]
    PB --> PL["m33-production_log"]
    PL --> FG["m4-finishedgoods_master"]
    FG --> DL["m8-dispatch_log"]
    DL --> DR["m9-dispatch_record<br/>(café)"]
    DL --> KDR["m19-kdispatch_record<br/>(kiosk)"]
    DR -.-> PS["m10.2-product_stock"]
    KDR -.-> KS["m13.4 / m10.3<br/>kiosk stock"]
    PI["m10.1-product_information"] --> PS
    SH["m16_shift_xmaster"] --> TM["m11.1-transaction_master2"]
    TM --> OI["m11.2-order_items2"]
    OI --> VM["m12-void_master"]
    SH --> ZM["m17-day_zmaster"]
    KC["m14-kioskcart_master"] --> KI["m14.2 / m14.6<br/>order lines"]
    KC --> KT["m14.3-kiosktransaction_master"]
    KT --> KO["m14.4-kioskorder_master"]
    KT --> KV["m14.5-kioskvoid_master"]
    KZ["m17.2-shift_zmaster"] --> KT
```

Dotted arrows are links made in code rather than by a foreign key: when a dispatch is received, the page finds the matching product and creates its stock batch.

- The café matches a dispatched product to a POS product by **recipe category + recipe name + size name**. A POS product that comes from the bakeshop must therefore keep the recipe's exact name.
- The kiosk matches by the recipe size id (`recvar-Id`), ready-made cakes first, then custom base cakes.

### 7.4 Status values

| Table and column | Values | Meaning |
| --- | --- | --- |
| `m3-production_batch` · `prodbatch-Status` | `Pending`, `Finished`, `Cancelled` | Waiting in the queue, logged, or dropped |
| `m4-finishedgoods_master` · `fgm-Status` | `In-Stock`, `Expired` | |
| `m8-dispatch_log` · `dl-Status` | `Pending`, `Received`, `Cancelled` | Sent by Inventory; accepted or refused by the receiving side |
| `m16_shift_xmaster` · `sxm-status`, `m17.2-shift_zmaster` · `szm-Status` | `Open`, `Closed` | |
| `m11.1-transaction_master2` · `tm-Status` | `Completed`, `Voided Order` | |
| `m12-void_master` · `vm-VoidType`, `m14.5-kioskvoid_master` · `kvm-VoidType` | `Pre-Checkout`, `Post-Checkout` | Before payment (no effect on sales) or after (deducted from sales) |
| `m14-kioskcart_master` · `kcm-OrderStatus` | `Payment Pending`, `Paid`, `Voided` | The order as the customer placed it |
| `m14.3-kiosktransaction_master` · `ktm-Status` | `Order Pending`, `Completed`, `Voided Order` | The payment |
| `m14.4-kioskorder_master` · `kom-Status` | `Order Pending`, `Completed`, `Voided` | The hand-over queue |
| Payment mode (`tm-PaymentMode`, `ktm-PaymentMode`) | `Cash`, `E-Wallet`, `Bank` | "Bank" is shown as "Bank Transfer" on some screens |
| `tm-DiscountMode` / `tm-DiscountType` | `None`, `Itemized`, `Shared Bill` / `SC`, `PWD` | |

### 7.5 Things to know before changing the schema

- **Three recipe-size tables.** Pages read `m222-recipe_variant3`, but the formula table's foreign key points to `m222-recipe_variant2`. "Add variant" in the recipe page inserts only into `variant3`, so a new size cannot take ingredients until the same id also exists in `variant2`. The migrations add rows to both for this reason.
- **Timestamps that update themselves.** `kcm-OrderDate`, `ktm-TransactionDate`, `dl-Timestamp`, `hist-Timestamp` and `waste-Timestamp` are `ON UPDATE CURRENT_TIMESTAMP`. Any `UPDATE` on those rows must set the column to itself (`SET col = col`) or the original time is lost. The kiosk code does this for its two columns; the daily ticket number depends on it.
- **Names that no longer fit.** `tm-ScDiscount` holds PWD discounts too. `m12-void_master.tm-ItemId` stores an order-item id. `m16_shift_xmaster` uses an underscore where the others use a hyphen.
- **Character set.** Tables are `utf8mb4`, but the connection asks for 3-byte `utf8`. Emoji are therefore refused in cake messages and notes.
- **Backup.** After any change to the schema or the reference data, refresh `invtest/sql/cl-inv_test_final.sql` so a new install still works:

  ```
  C:\xampp\mysql\bin\mysqldump -u root cl-inv_test > invtest\sql\cl-inv_test_final.sql
  ```

---

## 8. Inventory system

Folder `invtest/`. Sign-in page: `invlogin.php` with two choices, **Admin** (owner or admin account) and **Baker** (no password).

### Pages

| Menu | Page | What it does |
| --- | --- | --- |
| Dashboard | `dashboard.php` | Nine figures: low stock, out of stock and expiring ingredients; stored, dispatched and expiring finished goods; pending batches, units produced and units lost today |
| Inventory › Raw Ingredients | `category.php` → `item.php` → `master.php` | Categories → ingredients (add a new one) → one ingredient's batches, with **Stock in** and **Stock out** |
| Inventory › Finished Goods | `finishg.php` | Unexpired finished stock. **Edit** quantity or expiry, **Dispatch** to the café or the kiosk |
| Operations › Recipes | `rcategory.php` → `ritem.php` → `rmaster.php` | Categories → recipes (add a new one) → one recipe: sizes, ingredient list, FIFO cost, photo upload |
| Operations › Production | `prodform.php` → `prodqueue.php` → `prodlog.php` | Plan a batch → the queue → log the result |
| Records › Dispatch Log | `dispatchlog.php` | Dispatches by status: Pending, Received, Cancelled |
| Records › Waste Log | `waste.php` | Losses with their cost, by day, week, month or year |
| Records › History | `history.php` | The change log |
| Account Management | `accmgmt.php` | Owner only: add, edit, deactivate and reactivate admin accounts |
| (account menu) | `myacc.php` | Change your own name, username or password |

### Rules

- **Stock levels.** Only batches with quantity left and an expiry date after today count as stock. An ingredient is *out of stock* at zero and *low* at or below its threshold. A batch is *near expiry* at 7 days or fewer.
- **Stock in.** The price entered is the **total paid for the batch**; the unit price is that total divided by the quantity bought.
- **Recipe cost (FIFO).** For each ingredient line, the page takes unexpired batches oldest expiry first and prices the needed quantity at each batch's unit price. Units are converted (kg↔g, L↔mL, cups, spoons, ounces). The cost shows as *Unavailable* when a size has no ingredients, a unit or quantity is invalid, or the unexpired stock cannot cover a line.
- **Production.**
  1. *Plan* (`prodform.php`): choose category, product, size and batch quantity; the page shows what is needed against what is in stock.
  2. *Queue* (`prodqueue.php`): the batch is `Pending`. Nothing has been deducted yet. It can be edited or cancelled.
  3. *Log* (`prodlog.php`): enter the good quantity with a best-before date, and the lost quantity with a reason. In one transaction the ingredients are deducted (oldest first), the production log is saved, lost units go to the Waste Log at recipe cost, good units become finished goods, and the batch becomes `Finished`.
- **Dispatch.** Choose **For Retail** or **For Kiosk Order** and a quantity. A destination is offered only if it sells that product. The dispatch is saved as `Pending` and the stock stays in Inventory until the other side receives it.
- **Expiry write-off.** Opening the Waste Log as an owner or admin records expired finished goods and expired ingredient batches as waste.
- **The Baker** can view everything and run production (plan, confirm, log) but cannot stock in, edit recipes, edit finished goods or dispatch.

---

## 9. POS system

Folder `postest/`. Sign-in page: `plogin.php`, which also has a **Z-Report** button that becomes available once the day can be closed.

### Pages

| Menu | Page | What it does |
| --- | --- | --- |
| Counter | `counter.php` | Product grid, cart, discounts, checkout. Cashiers only (the owner can look; managers cannot open it) |
| Supply › Incoming | `incoming.php` | Pending dispatches for the café: **Accept** (enter the quantity that arrived) or **Cancel** |
| Supply › Inventory | `pcat.php` → `pmaster.php` → `pinfo.php` | Stock on hand by category, product and batch |
| Records › Transaction | `transaction.php` | Sales, with details, receipt reprint and **Void event** |
| Records › Dispatch Records | `dprecords.php` | What was received or cancelled |
| Records › Product Waste | `pos_waste.php` | Expired and voided-as-waste stock |
| Records › Shifts | `pxreport.php`, `pzreport.php` | X report per shift, Z report per day |
| Records › Void Records | `voidrecord.php` | Every void with the cashier and the manager accountable |
| Settings | `pcat.php`, `pmaster.php` | Categories and products: add from the bakeshop's recipes or as an outside product, set prices |
| Settings › Accounts | `paccmgmt.php` | Owner only: retail cashier and manager accounts |

### Rules

- **Shifts.** A cashier enters the opening cash to open a shift. At most **4 shifts** can be opened per day across all cashiers. Logging out asks for the counted cash, closes the shift and prints the X report. Expected cash = opening cash + cash sales − cash voids; variance = counted − expected.
- **Sale.**
  - Invoice numbers are `OR-YYYYMMDD-NNN`, a sequence that restarts each day.
  - Payment is `Cash` (amount tendered and change), `E-Wallet` or `Bank` (a reference number is required).
  - Stock is taken from the batch that expires soonest. A batch cannot be sold on its expiry date.
- **Senior citizen and PWD discount.** One type (SC or PWD) per sale, 20%, in one of two ways. Each discounted customer's ID number and name are recorded and printed.
  - *Itemized*: tag chosen items. Discount = 20% of the tagged items' price.
  - *Shared Bill*: for a group. Discount = bill ÷ total people × qualified people × 20%.
- **Whole cakes and slices.** A slice product is linked to its whole 8" cake. When a sale needs more slices than are cut, checkout cuts the oldest whole cake into 8. Cut slices keep for at most 2 days and never longer than the cake itself. A slice always costs exactly one eighth of the whole cake.
- **Voids.**
  - *Pre-Checkout* (removing an item or clearing the cart) needs a retail manager's username and password. It is recorded but affects neither stock nor sales.
  - *Post-Checkout* ("Void event" on a completed sale) voids the whole sale. Each item is either returned to stock or written off as waste. The sale becomes `Voided Order` and the shift's expected cash is corrected. A cashier needs a manager's approval; the owner does not. A sale can no longer be voided once its day has a Z report.
- **Receiving.** The owner or a manager accepts a dispatch directly; a cashier needs a manager's credentials. The received quantity can be lower than what was sent; the rest stays in Inventory.
- **Z report.** Ready when the day has 1 to 4 shifts and all are closed. It adds the day's net sales to the running grand total. After it is generated, no new shift can be opened that day.

---

## 10. Kiosk system

Folder `kiosktest/`. It has two sides.

### Customer side (no sign-in)

| Step | Page | What happens |
| --- | --- | --- |
| Start | `landing.php` | "Tap Start to begin your order" |
| Menu | `4cards.php` | **Design Your Own** or **Signature Collection** (two more cards are marked "Coming soon") |
| Ready-made cakes | `standard/scitem.php` → `standard/scinfo.php` | Pick a group, a cake, a size and a quantity |
| Cake Builder | `custom/custom.php` | Eight steps: Shape, Size, Finish, Sides, Colors, Toppings, Message, Review |
| My Orders | `cart.php` | Review the cart, then enter name, contact number and address |
| Ticket | `ticket.php` | The ticket number prints; the customer pays at the counter |

- The cart lives in the PHP session until the order is placed. Prices are read again from the database at checkout.
- Checkout asks for a name (2 to 100 characters), a Philippine mobile number (`09XXXXXXXXX` or `+639XXXXXXXXX`) and an address (5 to 255 characters).
- Ticket numbers start again at 1 each day.
- The order is saved as `Payment Pending`. Nothing is charged and no stock is reserved yet.
- Cake Builder limits: up to 4 kinds of topping, a message of up to 40 characters, notes up to 200, quantity up to 50, an optional pickup date (today or later), allergens to avoid, and an optional photo for the top of the cake. The builder shows no price; the price of the chosen size and finish appears in My Orders. Toppings and the photo do not change the price.

### Staff side

Sign-in page: `custom/login.php` (owner or bakeshop cashier).

| Menu | Page | What it does |
| --- | --- | --- |
| Counter | `posk/kcounter.php` | Orders waiting for payment. Adjust quantities, void before payment, take the payment |
| Order Pending | `custom/kmaster.php` | Paid orders waiting for hand-over, marked *Ready to finish* or *Waiting for stock*. **Finish order**, reprint, void a paid item |
| Supply › Dispatch Receiving | `kdispatchreceiver.php` | Receive or cancel dispatches sent "For Kiosk Order" |
| Supply › Inventory | `kinventory.php` | Two cards with the units in stock, opening Standard Cake Stock and Custom Cake Stock |
| Inventory › Standard / Custom Cake Stock | `standard/scstock.php`, `custom/cproductstock.php` | Stock by cake and by batch, and what pending orders still need |
| Records | `posk/krecords.php` | New stock, transactions, void records, shifts. A shift row can reprint the Z report of its day |
| Z-Report | `custom/zmaster.php` | The day's report |
| Custom Cake Setup | `custom/citem.php` | Owner only: rename base cakes and set the price of each size and finish |
| Account Management | `custom/kaccmgmt.php` | Owner only: bakeshop cashier accounts |

- **Shifts.** A cashier enters opening cash at sign-in and the counted cash at log-out. At most 4 shifts per day. There is no X report at the kiosk.
- **Payment.** `Cash`, `E-Wallet` or `Bank`. Invoice numbers are `KS-YYYYMMDD-NNN`. Only a cashier on shift can take a payment. The receipt prints in the background.
- **Finishing.** An order can be finished only when every cake on it is in the kiosk stock. Finishing deducts the stock (soonest expiry first) and marks the order `Completed`. Stock arrives only through Dispatch Receiving.
- **Voids.** *Pre-Checkout* reduces or removes an unpaid line. *Post-Checkout* refunds a paid item: the amount comes off the shift that took the payment, and if that shift is already closed its saved totals and the later grand totals are corrected.
- **Z report.** One per day. A cashier can see it once at least 1 shift of the day exists and all are closed; the owner can see it at any time.

---

## 11. Sales system

Folder `salestest/`. Sign-in page: `slogin.php` (owner and admin accounts only). It shares the Inventory session, so signing in to one opens the other.

Sales has no tables of its own. It reads the POS and kiosk tables.

| Menu | Page | What it shows |
| --- | --- | --- |
| Dashboard | `dashboard.php` | Net revenue, completed orders, average orders per day and the kiosk payment queue; a sales trend chart by channel (this week or seven months); revenue share by channel for a chosen month; top 5 items per channel; the latest 5 transactions |
| Sales Report | `sreport.php` | For today, a week, a month, a quarter or a year: orders, gross revenue, discount and net revenue per channel; payment mode breakdown; voided items and void sales |
| Transaction History | `thistory.php` | Tabs **PoS-Retail** (`tretail.php`) and **PoS-Kiosk** (`tkiosk.php`): every transaction with its items; POS receipts can be reprinted |
| Account Management | `accmgmt.php` | Owner only: the same admin accounts page as Inventory |

What counts as a sale:

- **POS:** a transaction with status `Completed`, valued at its amount due (after discount), dated by the sale time. A sale voided after checkout becomes `Voided Order` and drops out.
- **Kiosk:** a transaction with status `Order Pending` or `Completed` (that is, paid), valued at its amount due **minus** any Post-Checkout voids, dated by the payment time. The definition is in [salestest/kiosk_sales.php](salestest/kiosk_sales.php).

---

## 12. Sample data

The database backup is ready for a demonstration. **All of it is sample data**, not the bakery's real recipes, prices or customers.

- 57 ingredients with sample prices, 54 recipes with 199 sizes and sample formulas, 50 café products, 21 ready-made kiosk cakes, 99 custom cake sizes and finishes.
- A generated history from **16 September to 13 December 2026**: about 5,700 café sales, 966 kiosk transactions, 2,392 production logs, 2,402 dispatches, with shifts, Z reports, waste and voids. One simulation produced all of it, so the four systems agree with each other.
- Customer names, contact numbers and addresses in the kiosk orders are made up.
- Custom cake prices are placeholders worked out from the standard cake prices.
- Recipe and product photos are free-licence images (see [Credits](#15-credits-and-licences)).

Because expiry is checked against today's date, a copy opened long after December 2026 will show most stock as expired. Run a production batch and dispatch it to have something to sell.

---

## 13. Security notes and known limitations

The project is a capstone system built for a local network. What is in place is described in [section 5.3](#53-forms-and-data-safety). These are the known gaps, kept here so the next developer does not have to rediscover them.

**Set-up and deployment**

- The database connection uses MySQL's `root` user with no password, which is XAMPP's default. Create a dedicated user before putting the system on a shared machine.
- `invtest/temporary.php` and `postest/ptemp.php` create accounts without a sign-in. They answer only to `localhost`. Remove them from a server that other people can reach.
- Every link is written as `/cl-test/...`, so the folder name is fixed.

**Sign-in**

- There is no limit on failed sign-in attempts and no idle time-out for staff sessions.
- Session cookie flags are PHP's defaults.

**Forms**

- These forms do not check a CSRF token yet: in Inventory, adding an ingredient or recipe, stock in and out, recipe sizes and ingredients, editing finished goods, dispatching, and the production queue and log; in the POS, adding or editing categories and products.
- The Z-Report button on the POS sign-in page can generate today's report without a sign-in, once the day's shifts are closed. This is by design, so the day can be closed after the last cashier has logged out.

**Behaviour worth knowing**

- A shift left open is resumed at that cashier's next sign-in, even on a later date, and blocks that day's Z report. No page lets the owner close another person's shift.
- A café Z report can be generated as soon as the day's first shift is closed. Generating it ends the business day, so no further shift can be opened that day.
- A Post-Checkout void at the POS deducts the items' full price, not the discounted amount that was paid.
- Kiosk stock is not reserved at payment. Two paid orders can both look "Ready to finish" for the last cake; the second one to be finished is refused.
- A kiosk ticket page can be opened by anyone who knows its order number. The customer side has no sign-in by design.
- Photos uploaded in the Cake Builder are never deleted, including those of abandoned orders.
- The kiosk's ready-made cake groups (Classic, Premium, Chicago) are fixed in the code; a new group will not appear by itself.
- In Inventory, the Dashboard's "Dispatched" figure is a fixed 0, and a stock-out's date and reason are entered but not saved.
- "This week" means Sunday to today on the Sales dashboard, Monday to Sunday in Transaction History, and an ISO week in the Sales Report.
- The Sales Report's tax section is a placeholder; prices are treated as non-VAT.
- `salestest/pxreport.php` and `salestest/pzreport.php` are empty files left from an earlier package.

---

## 14. Other versions of this project

This repository (`cl-test`) is the main version: flat folders, XAMPP and MySQL. Two other repositories hold variations of the same system:

- **CakeLab_BetaSys**: an experimental copy where the pages are reorganised into section folders.
- **SupaVerc_CakeLab** (private): an online version that keeps its data in Supabase (PostgreSQL) and runs on Vercel.

Changes are made here first unless they are specific to one of those versions.

---

## 15. Credits and licences

- **Fonts.** Inter (© The Inter Project Authors) and Baloo (© Ek Type), both under the SIL Open Font License 1.1. The licence files are in `assets/fonts/`.
- **Photos.** Recipe and product photos come from Wikimedia Commons, Openverse / Flickr and the WordPress photo directory under CC0, CC BY and CC BY-SA licences. Each photo's author, source and licence is listed in [assets/img/recipes/CREDITS.md](assets/img/recipes/CREDITS.md) and [assets/img/products/CREDITS.md](assets/img/products/CREDITS.md). Some are the closest available match to the product, not a picture of the bakery's own cake.
- **Bootstrap and Bootstrap Icons** (MIT), used only by the Cake Builder page, from local copies.
- **Cake Builder artwork.** The cake layers were rendered for this project in Blender.
