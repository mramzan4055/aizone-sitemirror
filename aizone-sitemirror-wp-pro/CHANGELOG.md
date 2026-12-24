# Changelog

## 15.25.0

- **Copy a Website finds the pages of modern websites.** Many websites build their menu in the browser, so the scan saw only the first page and one or two others. It now also reads every list of pages (sitemap) the website has. A test website with the same lists as a large company website: 625 pages found instead of 2. The main pages are ticked; articles and other languages stand below in groups of their own.
- **Websites made with Nuxt, Next.js, React, Vue, SvelteKit and similar tools keep their own program.** Menus open, tabs and sliders move and lower sections appear, as on the original. Each page is opened once in a small window while it is copied, so that everything it asks for comes along.
- Such a page can be edited. As soon as you save a change, visitors see your version, and its own moving parts stand still.
- **A Blog screen.** Write, plan, publish and take back posts without the WordPress screens: title, text, picture, category, time. What was not saved is offered again after a closed window, and two people cannot overwrite each other by accident.
- **Start your blog with one press.** It makes a page with all posts, shows every post with the header, footer, colours and fonts of the website, and adds a link to the menu. Four looks for the list and four for a post, with “Read next”, sharing, comments and a line that shows how far one has read.
- **Blog sections show your newest posts by themselves.** On sections that are already on a page this is a switch; they stay as they are until you press it.
- The blog and its categories may now be found by search engines. They were marked as “do not list” when our built-in list showed them.
- The built-in blog list, search and “not found” pages use the header and footer of the home page, also when no shared ones are set, and never the look of a page copied from another website.
- **Your own font.** Add the files of your brand's font under Site Styles and choose it like any other.
- **Four new sections:** a real map by address, a picture with points to press, several videos side by side, blog posts in rows.
- **Exports are about a third faster in our tests.** While pages are read, a second request already makes pictures lighter; while pages are written, it already packs the finished files. If the server does not allow it, the export does everything itself, as before. Same files in the ZIP.
- The fingerprint of a very large ZIP is worked out after the download is ready.
- **Fixed: a WordPress ZIP of a very large website stopped at the end** with “The migration manifest exceeds 8 MB”, or ran out of memory. The list of pages is now written page by page and may be three times as long. Tested with 5,000 pages. A ZIP with a list above 8 MB needs version 15.20.0 or newer on the website that imports it.
- Exports that are running with 15.21.0 or later go on after the update.

## 15.24.0

- **Choose what to export: Published or All.** Both choices stand on the export screen with their number of pages. *Published* takes the live pages, posts and products. A category page joins when one of these pages links to it. *All* also takes every tag, author and category list, as before. Published is the new default, and the last choice is remembered.
- The screen says how many drafts, private pages and pages with a password stay out. They were never exported, and neither are pictures that no page shows.
- **Links to lists that are not in the ZIP become plain text**, so nobody lands on the old website. The report says how many.
- **The second and later pages of a list come along.** “Older posts” led back to the old website until now.
- **Fixed: a page that lists a post with a password was left out as private.** Only the protected post itself stays out.
- A published page that is hidden from search engines, such as a privacy page, comes along when a page links to it.
- The page list and “Choose pages” can be narrowed to posts, products or pages, and everything shown can be ticked at once.
- **Pages made with a page builder are handled much faster on PHP 7.4 to 8.2.** A page with 4,000 elements was walked from the top again for each element.
- A page that a busy server answers with an error is asked for again after a short pause, not at once.
- **A finished export takes less space on your hosting.** The ZIP stays for 60 days; the working files stay for the newest export only. “Refresh pages” is offered there.
- Exports that are running with 15.21.0 or later go on after the update.

## 15.23.0

- **Pictures are saved many times faster on websites with a large Media Library.** The export searched the whole library again for every single picture. Now it reads the library once. A test website with 525 pages and 8,339 files on PHP 7.4 went from 3 minutes 49 seconds to 45 seconds, with the same ZIP.
- **Pages are read at full speed again.** That same search also held up the pages in 15.22.0.
- **The last check of the ZIP takes seconds instead of minutes** when there are thousands of files. Every file is still read back and compared.
- **Pictures that no longer exist do not cost time.** WordPress builds a “not found” page for each of them. After five such answers from one place, the others that are missing on the disk are noted in the report without asking.
- **The time left is shown in every step**, also for pictures, videos and the ZIP.
- Progress is written down less often on slow disks. Long videos are copied without the export looking as if it had stopped.
- A page that a busy server answers with an error is tried five times instead of three before it counts as missing.
- Long videos are also exported when the host uses its own test certificate for calls to itself.
- Exports that are running with 15.21.0 or 15.22.0 go on after the update.

## 15.22.0

- **The export no longer stands still when a host closes the way.** Some hosts have a firewall that blocks the server when it opens its own website too often. The export then waited for every single file. Now it notices this after a few seconds, looks for another way on the same machine, or lets the open tab bring the files. If the tab is closed, it waits up to 15 minutes and looks again every minute.
- **One bad file no longer stops everything.** If the server breaks off twice at the same file or page, that one is noted as missing in the report and the export goes on.
- **An export that is running with 15.21.0 goes on after the update**, with everything it has already saved.
- **Slow websites are read faster.** The export measures how many pages at once bring the most pages per minute, instead of a fixed rule. While the server builds pages, files are already taken from the disk. A foreign address that a plugin asks on every page is asked once for the whole export.
- A page may now take 40 seconds instead of 20 before it counts as missing.
- The screen says how many minutes are left and how long your server needs for one page. After an export of a slow website, “How to make this website faster” names what costs the time.
- Messages of other plugins stand above our screens, no longer inside the card. The running export in the history shows its real number of pages.

## 15.21.0

- **One file for old and new servers.** The plugin now runs on PHP 7.4 and everything after it. It looks at what the server has and uses the older way where something new is missing. Nothing has to be set. On a server older than that it does not start, the website stays up, and a message says how to change the PHP version.
- Checked on a WordPress network (Multisite): installed for the whole network, used on the main site and on a second site.
- **Colours and sizes as buttons on the product page of any theme.** Round colour buttons and small size boxes instead of “Choose an option” lists. The picture changes with the colour, sold-out choices are crossed out, and the name of the choice stands beside the label. The colour comes from its name or from the one you choose under Products. They also work in an exported HTML copy.
- Switch: Store Settings → Colours and sizes. The store designs of this plugin keep their own buttons, and another swatch plugin keeps its job.

## 15.20.1

- **Product pages of a closed store are exported.** While WooCommerce is in “Coming soon” mode, visitors get a waiting page instead of the products, and the export saved that page for every product. The export now carries a key of its own and reads the real pages. The key works only while that export runs. The result screen says that the store is still closed and links to the switch.
- The result screen warns when many pages look exactly the same, for example because a maintenance page stood in front of them.
- **All pictures of a product come along**: the second picture on the card, the pictures of each colour and of each choice. Before, they loaded from the old website.
- Links with a filter, a category or “add to cart” open the matching page inside the ZIP.
- “Add to cart” in the HTML copy says that a copy cannot take orders and links to the online shop.
- **Download at full speed.** The web server now hands out the finished ZIP itself, and the browser downloads it like any other file. Before, it came in small parts, one after the other, through WordPress.
- **Opening another screen or closing the page no longer stops a download**, and a broken download can go on. The ZIP gets an address nobody can guess. It works for six hours, or until you delete the export. A host that does not allow this gets five parts at the same time instead of one.
- **Your own pictures come from your own server.** WordPress.com's picture server (`i0.wp.com`) and similar services only repeat files of your website. The export now takes the original from your Media Library, in the right size.
- **Pictures, fonts and styles of other websites are copied into the ZIP by themselves.** Switch: Customize → “Copy pictures from other websites into the ZIP”. Scripts of reviews, chat and maps stay live, because a copy of them would stand still.
- **“A few files missing” appears only when one of your own files or pages is missing.** Everything else is listed under “Files and links outside this website”, with each broken link and the page it is on.

## 15.20.0

### Export: fast, and in the background

- **The export runs on the server by itself.** Start it and close the tab if you like. It stops only when the ZIP is ready or when you press Pause or Cancel. If the server restarts in the middle, it goes on from the last saved step.
- **Much faster.** Several pages are read at the same time, your own files come straight from disk, and progress is saved every two seconds instead of after every few files. A test website with 1,069 pages and 2,361 files took 1 minute 28 seconds to 1 minute 45 seconds. The version before had read half of it after 6 minutes 40 seconds.
- **Lighter pictures cost less time**: the heaviest first, at most 20 seconds, and the result is kept for the next export.
- **The ZIP is written step by step**, so a time limit of the host no longer stops a large export at 97 %.
- **Hosts that slow robots down** (429, 503): the export waits a moment and goes on. Before, it failed or left pages out.
- **Hosts where WordPress cannot read its own pages** ("loopback" problem): the open tab still does the reading, now several pages at once and compressed. The screen tells you when the tab has to stay open.
- Files that server rules close for visitors never get into the ZIP, also when they lie in an open folder.
- Up to 40,000 files and 3.9 GB in one export (before: 12,000 files and 1 GB). The import accepts the same sizes.

## 15.19.1

Tested on an ordinary host: Apache with PHP-FPM, https, 128 MB of memory, files that belong to the web server.

### Fixed

- **A new website whose pages could not be found.** If WordPress still used addresses such as `?page_id=12`, applying a website design left About, Services and Contact with "Not found" on Apache and LiteSpeed hosts. The addresses are now set the way the host can really answer, and tested first.
- **Checkout with a missing field**: on a computer the message landed in the middle and the two columns came apart. It now stands on top, below the header, and each missing field is marked in red.
- **Cloudflare and other proxies**: visitors were seen as one and the same, so a few wrong tries of a robot could keep customers from making an account or sending a message. Each visitor now counts for himself. Forged headers are ignored.
- 20 new accounts an hour from one address instead of 6, because many phones share one address of the mobile network.
- **Export of a shop** no longer says that files are missing because checkout and "Lost password" cannot be part of a copy.
- When the plugin is deleted with "remove my data", messages under Spam go too.
- On a phone, a dark line above the picture at the top of two website designs.

### Better

- The dashboard also lists numbers and promises that are only samples, such as "6 days a week".

## 15.19.0

### A new name and logo: Sazavo

- The plugin is called **Sazavo** on every screen, with its own logo. The folder, your settings and your pages stay as they are. One line changes the name everywhere (see README).

### Import and export

- **Copy a website by its address**: the copy now looks like the original at every width. You are not asked for a format any more; files are recognised.
- **Exported websites are lighter**: large photos are sent as WebP at a sensible size, pictures below the first screen load when they are reached, videos wait until they are played. Fonts of Google travel with the export.
- Videos and other files up to 512 MB are included.
- **Your exports** stay in the list for 60 days with Download, Try missing files again and Delete. They are no longer lost when the server empties its temporary folder.

### Forms, email and spam

- **Spam protection** for contact forms, create account, log in and reviews, without a puzzle for the visitor. Junk is kept in its own tab for 30 days, so nothing real is lost.
- **Email settings** under Messages: receiver, sender name, sending through your own mailbox, a test button that says what is wrong in plain words, an automatic thank-you.
- **New customers**: you are told, and they get the welcome email of WooCommerce. Both can be switched off.
- **Contact Form 7**: its messages are kept in Messages, and one of its forms can take the place of ours in a design.

### Websites without a shop

- All eight designs are new: own pictures for each trade, new colours and fonts, new header with a line on top, new footer that only links to pages you have.
- **Phone, email and address** are written once and change on every page.
- The dashboard lists what is still a sample and where.
- Buttons lead to the page that fits their words. Before, they led nowhere. If your site already had a page called About, the menu now opens the right one.
- Made-up numbers such as "4.9/5" and "1,200 customers" are gone.

### Store and website designs on every screen

- Headers, category bars, footers and sections were checked at five to seven widths from 320 to 1440 pixels. Between phone and computer, cards, prices, reviews and pictures now stand side by side instead of one huge column.
- Long shop names fit the header and footer.
- Footers show your largest categories and how one can pay.

### Faster

- A page that shows nothing of the shop no longer loads the styles and scripts of WooCommerce.
- Screens of the plugin no longer load the command search of WordPress (about 3.5 MB of scripts).
- The rupee sign no longer makes phones download a second font file.

### Fixed

- With "less movement" switched on in the device, pictures and moving parts slid under the next section.
- The welcome email of WooCommerce showed "u2019" in place of an apostrophe.

## 15.18.0

### Easier to find

- The menu now stands **right above WooCommerce**, with its own icon, and is called **SiteMirror**. In the list of plugins: "SiteMirror – Website & Store Builder". The folder, your settings and your designs stay as they are.
- Every screen has the same top: the shop bar, its name and one line that says what it is for. One blue for all main buttons.
- **More Tools** and **Templates** are one line for each part. Press a line to open it; it stays open while you work there.
- **Edit Pages** shows your home page first, then the pages of your store, then the others, each with its address and when it was changed.
- Header & Footer, Site SEO, Performance and Menus are rewritten in plain words and work on a phone. Menus are named after their links instead of "Div".

### Messages (was: Form Entries)

- New messages are counted in the menu and on the dashboard.
- Answer by email, WhatsApp or phone with one press. Search, one tab for each form, download for Excel.
- Deleting moves to the bin, with Undo.

### When something goes wrong

- **Logged out in the middle of work**: you are told, what you typed stays, and after logging in the same form can be saved.
- No internet, a server that stops, a security filter of the web host: each is said in words, and the button can be pressed again. A notice printed by another plugin no longer makes a saved change look failed.
- **A broken part never takes the page down.** The visitor sees the rest of the page; the dashboard tells you, and More Tools has a text to send to whoever helps you.
- WooCommerce switched off: the dashboard says so, and links to shop screens lead there.

### Fixed

- Templates: the scripts of this screen were missing, so the phone menu of WordPress did not open there.
- Templates said that pages "lost their styles" although nothing was wrong with them.
- A category without a picture shows its newest product instead of a letter.

## 15.17.0

### Package deals: several products for one price

- **Products, Make a deal**: search the products, say how many of each, write one price. The form adds up what they cost one by one and has buttons for 10, 15, 20 and 30 % off. That sum is the crossed-out price, and it follows when one of the products changes its price.
- **Occasion**: Ramadan deals, Eid deals or your own words. Every occasion gets its own page by itself.
- **First and last day**: the deal appears and disappears by itself. With a last day customers see a countdown.
- **Colour and size**: let the customer choose, or fix one in the deal.
- **Stock** is taken from the products inside, and comes back when an order is cancelled. A deal and the same product alone in one cart are counted together, so nothing is sold twice. A deal is sold out when one of its products is.
- **Orders**: the deal is one line with its price, and below it every product to pack, marked "Included": on the order, the slip, the emails and the tracking page. The courier file and the WhatsApp message name the deal once.
- **Section "Store: package deals"** for any page: what is inside, old price, saving, countdown. Choose one occasion or all. Without a deal nothing is shown.
- New tab **Deals** in Products. A copy of last year's deal is a good start for this year's.

### Fixed

- With a block theme, a product that could not be put in the cart (for example too many pieces) was refused without a word. The reason is shown now.

## 15.16.0

### Fill the shop quickly

- **Products, Add from Excel**: up to 1,000 products from an .xlsx or CSV file, or copied cells. The columns are found by their headings and can be changed. You see what is new, what changes and what has a mistake before anything is written.
- A product that is in the shop already (same code, or same name) is changed, never added twice. An empty cell changes nothing.
- **Pictures** by file name (choose all files at once) or by web address. **Colours and sizes** as "S, M, L" in one cell. Categories as "Clothes > Shirts".
- Breaks the connection? Press the button again and it goes on where it stopped.

### Several products at once

- Tick products, or all that were found, then **Change prices**: start or end a sale, raise or lower by percent or amount, with rounding and a last day. Each old and new price is shown first. A sale never makes a product dearer.
- Show, hide, add to a category or move to the bin.
- **Undo** takes back the last import or change as a whole. Pieces sold meanwhile stay sold.

## 15.15.0

### Emails that say what happened

- **Sent**: the customer gets "Your order #1024 from your shop is on its way", with courier, number and a button to your tracking page. Before, the subject was "A note has been added to your order".
- **Delivered**: the email says "was delivered". Before, WooCommerce wrote "is on its way" at this moment.
- **Cancelled**: you choose whether the customer gets an email. Before, the customer heard nothing.
- The first email about an order has the button to the tracking page too; the order number is filled in there.
- Your logo is at the top of the emails when it is a PNG, JPG or GIF and WooCommerce has no other.
- Subjects and headings that you wrote yourself in WooCommerce stay as they are.

### Clean removal

- All tools, Advanced tools: a choice to delete the plugin's own settings, saved designs, drafts and form messages when the plugin is deleted. Off by default. Products, orders, customers, pages and pictures always stay.

## 15.14.0

### New

- **The courier file in your courier's own columns** (Store Settings, File for the courier). Paste the row with the headings of the courier's sample: names, phone, city, amount to collect, weight and more are found by themselves. Change what is not right, save once. **Try it with an example** shows how it works.
- Phone numbers can be written without the country code, the way couriers want them. Weight is in kg, whatever unit the shop uses; it stays empty when a product has no weight.

### Fixes after a full audit

- **Sales were counted from at most 1,000 orders.** A shop with more orders in 30 days saw too little. Every order counts now, and the dashboard needs less memory.
- The log in page linked to a privacy page that was not published yet. Visitors got a 404.
- Order numbers, names and star counts are read out completely by screen readers; pale grey words are darker; the "show password" button is large enough.
- Pages somebody may not open answer 403 instead of a server error.
- PHP 8.0: quotes in names are read the same way as in newer versions.

## 15.13.0

### Ready to open

- **Several orders at once.** Tick orders and press **Mark as sent**, **Print slips** or **File for the courier**. Paste the tracking numbers from your courier: they go to the right orders by themselves.
- **File for the courier**: a table with name, phone, address, city and the amount to collect, for the bulk upload of any courier.
- Slips say in large letters what has to be collected.
- **WhatsApp opens with the words ready**: "is everything right?" for a new order, the tracking number for a sent one. You press Send yourself.
- **Check my shop** in Store Settings opens your pages like a customer and lists what to fix: https, missing pages, products without a price, a cart kept by a cache, the sender of emails and more. It changes nothing.

### Fixes

- **With a cache plugin visitors kept seeing old prices, an old phone number or an old shop name.** Every change that shows on several pages now clears the page cache of LiteSpeed, WP Rocket, W3 Total Cache, WP Super Cache, WP Fastest Cache, SiteGround, Breeze, Cache Enabler, Hummingbird, Autoptimize, Hostinger and Cloudflare. Tested with WP Super Cache.
- A message about something that went wrong on the Orders screen stays long enough to read.

## 15.12.0

### Easier to run a shop

- **One bar on every shop screen**: Home, Orders, Products, Stock, Settings, Design. On a phone it stays at the bottom of the screen.
- **A short menu.** A shop sees its daily work first. Export, import, SEO and the rest are under **All tools**.
- **Send orders from the dashboard**: press **Mark as sent**, type the tracking number if you have one, done. **Undo** takes it back.
- **Change stock on the dashboard**: type the new number beside a product that runs out.
- **Store Settings is a list of lines.** Each line says what is set now and opens when you press it.
- **Designs & Pages** (before: Build a Page) shows one subject at a time, with smaller pictures on phones.
- Products has four tabs instead of seven. **Running out** also shows what is sold out.
- On phones prices are no longer cut off in the product list.

### Fixes

- An order that was cancelled in the meantime could still be marked as sent, and the customer got an "on its way" email.
- With WooCommerce's older order storage the dashboard counted parcels that were already sent as still to send.
- Right after a store was applied, pressing a colour or size could show an empty page for up to a few minutes.
- The number beside Orders in the menu also counted unpaid orders. It is now the number of orders to send.

## 15.11.0

### New

- **Preview before you apply**, under Build a Page. Look at any of the 7 stores and 8 websites, page by page, on computer, tablet and phone. Nothing on your website changes until you press Apply. Store previews work before WooCommerce is installed.
- **With or without sample products.** You choose when you apply a store.
- **Go back to the design before** with one button. Press it again and the newer design returns.
- **Dashboard for your kind of site.** A store sees sales, orders to send, stock that runs out and what is still to do. A website sees pages and messages. A new site gets three ways to start.
- **Stock in one list** (Products, Stock), colours and sizes included. One box per product: empty means no limit, 0 means sold out.
- **Order limits**: most pieces of a product in one order, for the whole shop or one product, and a smallest order. Checked on the product page, in the cart and at checkout.
- **Delivery by city**, delivery days, and a fee for cash on delivery, in Store Settings.
- **Name and logo** in Store Settings, shown in the header on every screen.
- **New log in page**: one card with two tabs, "Log in" and "Create account".

### Fixes

- **The main product picture was empty** with a block theme and newer WooCommerce versions. It now shows with every theme, even when WooCommerce's gallery script does not load.
- **The active theme could break the store**, most of all on phones: a second cart under the footer, blue links, large pictures in the cart. Our pages no longer take over anything from the theme. Snippets in functions.php keep working.
- The cart page could be moved sideways on phones and tablets.
- Two people buying the last piece in the same moment could both get it. Now only one does.
- Saving a product while orders came in brought sold pieces back into stock.
- On phones the header takes less room while you scroll.
- The arrows of a banner no longer lie over its words.
- Building a website again moves its earlier pages to the Trash instead of deleting them.

## 15.10.0

### New

- **Four more complete stores**, each for one kind of shop, under Build a Page:
  - **Wardrobe** for clothes and shoes: tall pictures, one outfit to buy together, shopping by colour, a size guide on every product.
  - **Pocket** for phones: a colour chooser in the opening, shopping by budget, phones compared side by side.
  - **Voltage** for electronics: banners, deals with a countdown, shopping by room, full specifications.
  - **Solo** for one brand: dark and large, one product at a time.
- Each brings its own header, footer, home page, list page and product page, and sample products that fit. Cart, checkout, account, tracking, contact and rules follow the design. The pictures were modelled for this plugin.
- **Five new parts** for any page, all filled from your products: one product with its colours, a product with what goes with it, shop by colour, shop by budget, compare products.
- **Four new fonts** in Site style: Bodoni, Onest, Archivo and Sora. They are sent from your own website, and only when chosen.

### Better

- Choosing another store design moves the untouched sample products of the earlier one to the Trash. Your own products and samples you changed stay.
- Shop pages are made in about half the time. A home page with many products asks the database about 160 questions instead of more than 500.
- "You may also like" fills up with other products when a category has only a few.

### Fixes

- On phones the text of a product page jumped while the pictures loaded.

## 15.9.0

A complete online store

- **Three ready store designs** under Build a Page, "Complete online stores": Everyday (calm, for any shop), Bazaar (busy marketplace) and Studio (quiet and premium, for one brand). One press makes the home page, list page with filters, product page, cart, checkout and account, with 45 sample products in 8 categories. All pictures were drawn for this plugin. Every part can be changed in the editor.
- **Try another design without losing anything.** Each design keeps its own pages, header, footer and colors. Choose an earlier one again and your changes are back.
- **Choices with their own price.** Colour, size, or memory such as 6 GB + 128 GB, as buttons. A press changes the price, the picture and the stock, and the address keeps the choice, so it can be shared.
- **A full product page.** Several pictures, highlights, description, specifications in groups, reviews with an overview and a form, "Buy it together", a share button, delivery and returns, related and recently viewed products.
- **Orders**, a new screen. See who ordered what, call or write on WhatsApp, print a slip, mark an order as sent with courier and tracking number, delivered or cancelled. The customer gets an email.
- **Store Settings**, a new screen. Seven steps show what is missing before the first order. On the same screen: contact details, country and currency, delivery price and free delivery, cash on delivery and bank transfer, offer codes, shop rules and a test email. Everything is saved in WooCommerce itself.
- **Shop rules.** Pages for delivery and returns, privacy and terms, with questions to answer. A page cannot be published while a question is still open.
- **WhatsApp button** in the corner of the store. On a product the message already names it.
- **Sales day by day and best sellers** in Orders, and a list "Almost sold out" in Products.
- An order that waits for a bank transfer stands under "Not paid yet" until you press **Payment received**.
- **Track your order.** Customers fill in the order number and their email or phone, no account needed. Logged-in customers see the same steps in their account.
- **Log in and create account** open from the side. The store switches on accounts in WooCommerce; ordering without an account stays possible.
- **Contact page and 404 page** in the design of the store. Contact messages arrive in Form Entries and by email.
- **Quick view.** Choose colour and size right on the home or list page.
- **Products**, a new screen. Add, change, copy and remove products in one simple form. Prices, sale prices, stock and the picture can be changed right in the list. Removed products go to the bin and come back with Undo.
- **Sale until.** Give a sale an end date. The normal price returns by itself and a countdown shows the real time left.
- Search with suggestions, filters without reloading, saved items, a cart that opens from the side, and a cart page that counts by itself.
- Works with WooCommerce. Without it nothing is loaded, and the store parts in your pages wait until it is back.

More control

- **Who can edit** (More Tools). Give a role full editing, or "Text and pictures only": a small editor in which words, pictures and links can be changed but the design cannot.
- **Dynamic text, pictures and links.** Show the page title, a custom field, an ACF field or a product price. When a field is empty, what you typed is shown.
- **Who sees this.** Show a part only to people who are logged in or out, to a role, on some pages or in one language. The server takes it out, so others never receive it.
- **Site style.** Round corners, spacing and text sizes for the whole website, with three sliders.
- **Versions of a shared section.** One shared section can look different on some pages and keep the words of that page. "Used on" lists the pages.
- **Next to other plugins.** Tested with Rank Math, Contact Form 7 and Elementor. A shared section can be placed on an Elementor page with the widget "SiteMirror section", or anywhere with `[smwp_section id="12"]`. Elementor no longer opens SiteMirror pages, where saving would replace the design.
- The plugin can be translated, and the editor works from right to left.
- For developers: your own sections, fields, conditions, template routes and product cards. See DEVELOPERS.md.

Fixes

- On cart, checkout and account pages made here, WooCommerce now does its own work first. Before, saving an address, changing account details and logging out did not work there, and the bank details were missing after an order.
- When a page or product gets a new address, the old one leads to the new one again, also with a 404 page of your own.
- With Rank Math and a block theme, pages had no title for search engines. While Rank Math was installed but not set up, they had no search tags at all.
- The scripts of other plugins in the footer could be stored in the page while editing and then ran twice.
- Product pages and posts that wear a design had the search title and address of the design page.
- Product pages could be shown in the design of the blog archive.
- "Check phone view" no longer reports words in a row that slides, or names shortened with dots on purpose.
- The editor offered to replace a whole shared section with plain text when its frame was selected.

## 15.8.0

Your site on every screen

- **You always see which screen you are changing.** The Style tab says so in one line. Beside each setting it says "set here", "from computer" or "other on phone", and a press takes you to that screen.
- **Check phone view** lists what is hard to use on a phone: parts wider than the screen, text under 12 px, buttons and links under 44 px, text that is cut off and parts that lie on top of each other. Press a result to select it. The first three can be fixed with one press, for phones only, and undone.
- **Order on tablet and phone.** Put the picture above the text on a phone without changing the computer view.
- **Pictures for each screen.** Shape, how it fills its space and the part that stays visible can differ on tablet and phone.
- **Another picture for phones.** Good for wide pictures. A phone loads only its own picture.
- **Grow with the screen.** Give a text its smallest and largest size, and it grows smoothly between them.
- Heading and text of a section can line up differently on tablet and phone.
- "Hide on the live site" is now at the top of the Style tab. Hidden parts stay visible in the editor, faded, on the screens where they are hidden.
- **Screen sizes** (in Tools, for the whole website): choose up to which width a screen counts as a phone or a tablet. The usual 767 and 1024 px stay the default.
- Choose the width of the tablet and phone view above the page.

Fixes

- On a small laptop the tablet view showed the phone layout, because it was squeezed below 768 px. Every view now has its real width and is scaled to fit.
- Setting how a picture is cut on phone or tablet changed it on every screen.
- Changing a date under "Schedule visibility" could also change which screens a part was hidden on.
- Links and fields of 40 to 43 px in ten ready-made sections are now 44 px on phones, when you add the section anew.

## 15.7.0

Full control of every section

- **Section look.** One panel for the background, text color, main color, space above and below, items side by side, content width, rounded corners and the line-up of the heading. Light, Dark, Soft and Brand backgrounds are one press, and text, small text, links and lines follow so everything stays readable. Spaces and columns can differ on computer, tablet and phone. It works on the sections of old pages too.
- **Settings** for sections that move or count: slider speed, arrows and dots, the end date and message of a countdown, numbers with a sign before and after, rings, the currency, prices and limits of the price estimator, the start of a before and after picture, the group names of a filter list and the groups of each card, video links, the speed of announcements and moving rows, monthly and yearly prices, WhatsApp and phone numbers, and the colors of dividers.
- **Change design.** Turn a section into another one of the same kind. Words, pictures, links and the section look stay. What has no place in the new design is counted for you, and returns when you change back in the same visit.
- **Reset.** A dot marks every setting you changed. Press it to go back. You can also reset all styles of one part, or the look of a whole section. Words and pictures are never touched.
- **Drag to reorder** cards, slides, reviews and other items, in the list or on the page. With the keyboard, use the arrow keys on the handle in the list.

Fixes

- A shared header or footer and a part of the page could have the same internal id, so a style given to one also changed the other. They are separated when a page is opened, without changing how it looks, and new parts no longer clash.
- A shared header or footer that was given another ready-made design had no styles on the other pages. Every page shows it correctly now.
- Text typed over a counting number, a ring or a monthly price on the page was replaced by the old value on the live page.
- Before and after pictures and scrolling scenes looked broken in the editor right after they were added.
- The price estimator shows one price when the lowest and highest are the same.

## 15.6.0

Your work is safe

- Automatic draft. A few seconds after a change your work is kept in the browser, and shortly after that on your website, apart from the live page. When you open the page again you can restore or discard it, also on another device. Drafts are deleted after 30 days.
- If someone else has the page open, the editor says who, and you can take over. The other person is told, and their work is kept as a draft. It also notices the WordPress editor and a second window of your own.
- A save no longer replaces a version saved elsewhere without asking. The replaced version stays in Version history.
- When a save fails, the editor says what happened and what to do: logged out, offline, page too big, blocked by the host, or a server problem. After logging in again or coming back online you carry on where you were.

Easier to start

- A short guide of four steps the first time you open the editor. Open it again from Tools, "Show the short guide".
- An empty page tells you what to do first.
- Clear messages inside the editor replace the browser's pop-ups. Deleting something shows "Undo" instead of asking first.
- Every icon button has a tooltip, and every field in the editor has a name for screen readers.

Fixes

- Version history could not restore anything: versions were damaged when they were stored. New versions restore correctly. Versions stored before this update cannot be repaired and are marked in the list.
- Saving a page whose styles had not changed added them again, so the page grew with every save. It no longer does, and a page that already grew is cleaned at its next save.
- Pressing Save right after typing could leave out the last words and still say "Saved".
- Changes made while a save was running are no longer counted as saved.
- Saving a page no longer puts back an older header or footer that was changed from another page in the meantime.
- Undo no longer leaves an outline around something that is not selected.

## 15.5.0

Pictures

- New "Pictures in this section" list in the Edit tab. Select anything in a ready-made section to see its pictures, including ones covered by text or a shade (sliders, video covers, full-screen heroes). Add, replace, describe or remove each one there.
- Places that had no picture before can take one: customer photos instead of initials, partner and client logos, the brand name in headers and footers, feature icons, the phone screen, the guide cover and the map. Removing the picture brings the original back.
- "Add a picture to this section" for sections made of text only, and a picture button for single cards and steps.
- Pictures from the Media Library now bring their smaller sizes, so phones load a smaller file. File names such as IMG_2034 are no longer used as the description.
- Replacing a picture, its description or an icon can now be undone, and marks the page as unsaved.
- Clicking a shade over a picture selects the picture. Double-clicking a covered picture opens the Media Library.

Items

- New item list for ready-made sections: add, copy, reorder or remove cards, slides, tabs, reviews, plans, steps, questions, menu links, logos and more. Tabs keep their buttons and panels together, and step numbers follow the order.
- "Add several pictures at once" for galleries, sliders and card lists.

Fixes

- Icons inside ready-made sections were not recognised, so "Change icon" was missing and a changed icon ended up inside the old one. Icons can now be selected, changed and styled, and keep their size and colour.
- Three sections shared style names and changed each other when used on one page (Tabs and Image tabs, Progress rings and Grid hero). They no longer do. Sections already on your pages are not touched.
- Adding the same section twice gives it its own ids, so two Tabs sections or two headers on a page work separately. The Tabs section can hold up to 8 tabs and works with the keyboard.
- A box with several parts no longer offers a text field that would flatten its design.
- Before / after pictures show correctly in the editor.
- Selecting a grid no longer adds a style to the page.
- Phones: larger tap areas in seven sections, no text under 12 px in the sections, and no sideways scroll in the wireframe hero or in a footer with many links at 320 px.
- Editor messages are only sent to the site's own address.

## 15.4.2

Fixes

- Forms in four ready-made sections (call-back form, booking, free guide, footer signup) were not connected: a visitor's message was not saved or emailed. They now work like the other forms and show up under Form Entries. Pages that already use these sections start working after the update.
- Forms inside a shared header or footer are now connected too.
- Booking: choosing a time now selects it, and the chosen time is saved with the request.
- The thank-you or error message appears under the button instead of above the fields.
- Numbers in the statistics section no longer get mismatched labels after the Builder rewrites the wording (for example "98 years of experience").

Ready-made sections

- Sample text is now neutral small-business text everywhere. Invented customer names, company names and claims (rankings, subscriber and rating counts) were replaced with clear placeholders.
- The preview you see before adding a section now matches what is inserted.
- All 101 preview pictures were made again, each section on its own.
- Headings are balanced, so a single word is not left on the last line.

Editor

- Add tab: basic blocks come first, and the small ready-made group is now called "Quick blocks" so it is not confused with the Sections tab.
- Plain names for the selected element (for example "Main heading", "Picture", "Link or button").
- Small styling fixes for the blog list and contents widgets, and for the link in the minimal hero.

## 15.4.1

- Easier editor for non-coders: the "Library" tab is now called "Sections", and the Add tab starts with a "Browse sections" banner. Rarely needed developer-style tools (hover effects, hide on devices, schedule, shared classes, brand colours) now live in a collapsed "Advanced" group at the end of the Style tab.
- Page layouts in the Builder were upgraded: Home, About, Services, Pricing, Portfolio and Landing now use the newest sections in a better order (trust strip, counting numbers, drawing timeline, price switch, guarantee, filterable projects, picture wall, review carousel). All 8 layouts were checked at desktop and phone width.
- Sample text in a few sections (centred hero, guarantee, trust strip, blog, newsletter) no longer talks about this plugin; it is neutral text to replace with your own.
- Inside a section, selecting any child now shows "Change this section's background picture or video", which jumps to the section's own media controls.

## 15.4.0

- Section Library is now a picture gallery. Every one of the 101 ready-made sections has a real preview picture, clear names and 13 plain groups (Headers and menus, Heroes, Features and services, About and story, Pricing and offers, Reviews and trust, Galleries and media, Team FAQ and tabs, Contact forms and CTA, Blog, Footers, Dividers and extras, Wireframes) with filter buttons and search. Drag a section onto the page (a blue line shows where it will land, always between blocks, below the header and above the footer) or press Add. Click a picture for a large live preview with Desktop, Tablet and Phone views and an "Add this section" button.
- Pictures are small WebP files shipped with the plugin (about 600 KB in total) and loaded only when seen; nothing is generated while editing and nothing is added to your visitors' pages.
- The live preview now runs the same small scripts as the real page, so sliders, tabs, counters and scroll effects work in it. Before, motion sections showed up half empty.
- Fixed: the wireframe features and call-to-action sections looked empty on their own; the "How it works" steps were squeezed into a thin column on phones; the price comparison table showed only one plan on phones.
- Pricing: the two price sections now share one look; plan title, text, price, list and button line up across the three cards on desktop (CSS subgrid, with a safe fallback). The card with a monthly / yearly switch no longer sits one card per line on desktop.
- Elements tab: Hero, Feature cards, FAQ, Pricing, Contact links and Process steps were redesigned to match the library.
- Editor: pictures can be uploaded, replaced and removed in one place (Upload new, Replace, Remove, focus point); any section can get a background picture or video with a darken slider. The canvas keeps a true desktop width when the window is narrow.
- Templates: "Save as template" keeps the whole section with its styles and icons. Saved templates are listed first in the Library and insert in one click.
- New page: you can start from a blank page; no HTML is asked for first (pasting your own HTML is still there under an optional box).
- Small phone fixes: larger tap area for several header, link and button targets.

## 15.3.0

- 12 new sections: progress rings, reviews as a stack of cards, a contents list that follows the reader, a notice bar with Accept and Decline, a price estimator with sliders, a service tag cloud, three section dividers (wave, curve, slant), a video that loads only when played (paste a YouTube or Vimeo link on it), tabs with a sliding highlight, and an announcement bar with changing messages. A new "Toolkit" page layout in Build a Page shows them together.
- New small script for these sections (about 2.9 KB compressed). It is printed only on pages that contain one of them and never in the editor. No library, no network request, no eval, no innerHTML. The video frame is created only after the link matches a strict YouTube or Vimeo pattern, and it uses the privacy-friendly YouTube address.
- Every section reads correctly with no script: tabs and reviews list one under another, rings show their final value, the estimator shows a starting price, and the notice bar and extra announcements stay hidden.
- Tabs are keyboard and screen-reader friendly (arrow keys, Home, End, proper roles). The notice bar remembers its choice on the device and sets a data-ais-consent attribute so a developer can connect it to a real consent tool. It does not block or load anything by itself.
- Announcements stop changing when the visitor uses "Pause motion" or prefers reduced motion (the first message stays).
- Many components first proposed for this release already existed (FAQ, before/after, photo viewer, announcement bar, bento grid, price comparison, team, logos, process, floating WhatsApp button, reading bar and back-to-top). They were not duplicated.

## 15.2.0

- 14 new sections and a new "Interactive" group: floating pill header, lamp hero, perspective-grid hero, timeline that draws as you scroll, project grid with filter and search, countdown, coverflow gallery, three-step quote form that saves every answer, drifting picture columns, masonry gallery, avatar trust strip, spinning text badge, style kit (ten ready button, text and card looks) and a "Pause motion" button for visitors.
- Pause motion: one switch that stops looping and timer animation across the whole site (including Motion and Effects) and remembers the choice. Scroll-driven motion is not changed.
- New script (about 3.4 KB compressed) printed only on pages that use one of these sections. Style kit rules are printed only for the classes a page really uses.
- A new "quote" form id is added for the step form through the existing form filter.

## 15.1.0

- 12 new effect sections (new "Effects" group in the Section Library, and a new "Effects" page layout in Build a Page): moving-colour hero with a changing word, cards with a light that follows the mouse, 3D tilt cards, flip cards, expanding picture panels, cards that stack as you scroll, a screen that tilts flat as you scroll, a picture that opens up as you scroll, orbit, cards that dim their neighbours, two rows of moving review cards, and prices with a monthly / yearly switch. Magnetic and ripple buttons are available as options on any button.
- All original code, no library and no network request. The effects script (about 2.9 KB compressed) and its styles are added only to pages that contain one of these sections; other pages get nothing extra.
- Pointer effects run only with a mouse and only when "reduce motion" is off, with one shared listener that updates once per frame. Scroll effects update only elements that are on screen. Endless animations pause when scrolled out of view. Text is written with textContent only.
- Without JavaScript, with "reduce motion", or in the editor, every effect shows its normal final state and all content stays visible and editable.
- Motion script: scroll work now reads first and writes after, skips scenes far off screen and skips writes that would not change anything. Number counters update one text node and only when the number changes.

## 15.0.0

- Build a Page: new screen that creates a whole website from ready sections (home, about, services, contact, pricing, portfolio, landing, blog and a Showcase page) using the business name, what you offer and the city. Eight kinds of business each get their own colours, fonts, look and motion, so sites no longer look alike.
- Section Library is back in the editor's Sections tab (it had been removed in 7.0.0). Search it, insert any section after the one you selected, and edit it like the rest of the page.
- 17 new sections: full-screen scroll scene, full-bleed parallax hero, pinned story, sideways scroll gallery, scrolling word band, counting numbers, zigzag rows, statement that lights up, hero slider, card slider, review carousel, tabs, photo grid with full-screen viewer, before/after slider, video pop-up player, closable announcement bar, floating call and WhatsApp buttons. Plus page title, image cards, location, and two navigation bars.
- Motion layer: fade, slide, zoom, blur, rise and flip entrances; word-by-word headlines; parallax; pinned scenes; scroll progress bar; shrinking sticky header; back-to-top button; soft page fade. Sliders, tabs, viewer and before/after work with touch and keyboard. With no JavaScript or with "reduce motion" on, everything is shown in normal flow. In the editor everything is un-pinned, visible and editable.
- Site design card: accent colour, dark colour, fonts, theme (clean, soft, bold, editorial) and entrance motion, applied to every built page and section.
- Sections now follow the site's colours, and tap targets are at least 44 px high on phones.

## 14.0.0

- Importing a plain HTML website now sets it up: pages in folders become nested addresses (/ur/about/), pages get short titles, the front page and site name are set, WordPress sample content is drafted, and old .html addresses redirect to the new pages. Importing the same site again updates its pages.
- Automatic SEO for imported sites when no SEO plugin is active: canonical, hreflang, Open Graph, Twitter card, schema (Organization, WebSite, WebPage, Breadcrumb, FAQ), sitemap exclusions, llms.txt, per-page SEO fields and a Site SEO screen.
- The website's own forms now save entries and send email, with English, Urdu and Arabic replies, with or without JavaScript.
- Moving the site to another address rewrites the old address in imported pages on the first admin visit. HTTPS redirect once the server has been seen on HTTPS.
- Exact copies are no longer restyled by the active WordPress theme.
- The editor opens configured sites with their scripts paused, so a save cannot keep an animation's temporary state.
- Sites in more than one language keep each page's own header and footer.
- The first images of a page are no longer lazy loaded. The spam trap no longer widens right-to-left pages.

## 13.1.0

- The WordPress admin bar now shows on SiteMirror pages when you are logged in, with "Edit with SiteMirror" (and links to Header & Footer, all pages and menus). Sticky headers move below the bar.
- Fixed the Edit Pages list not scrolling.
- Editor canvas: pages with a locked scroll, a stuck loading screen or hijacked mouse wheel can now be scrolled and edited. On live pages, a locked scroll and a stuck loading screen are released by the layout guard.
- Importing a multi-page website: image paths and page links written inside the site's JavaScript are now rewritten.
- The editor warns when a page is drawn by its own JavaScript, because text changes inside that area are overwritten on the live site. New sections are placed outside it so they are kept.
- New elements are added above the footer instead of below it.
- Forms inside popups now send and save their entries. Forms no longer put details in the address bar.
- Pages without a title get one. Escape closes editor dialogs. Studio sections have a sensible default width and padding.

## 13.0.0

- Header & Footer screen: one header and footer for the whole website, from ready designs or an existing page, edited once in the visual editor. Page content is not rewritten to apply them, pages can be excluded, and they can be downloaded and uploaded to another site.
- Layout guard: elements that stick out past the screen edge are pulled back inside, on the live page and in the editor. Sliders, off-canvas menus and positioned decorations are left alone. Can be switched off.
- Safe mode in the editor turns the page's own scripts off. It switches on by itself after a load that never finished.
- Fixed editing a shared header from a page of a different import saving to the wrong copy.

Notes: the shared header and footer appear on SiteMirror pages, not on pages drawn by the theme. Menu links in the ready designs are written when the design is applied; add later pages by editing the header. Uploading to another site does not copy images.

## 12.0.0

- Classes: save an element's styles as a shared class, apply it on any page, update it once. Style tab also offers the site's brand colours.
- Layout: Flex and Grid controls (direction, columns, gap, alignment) per element and per device.
- Components: a global section can hold different text, images and links on each page, while design changes still reach every page.
- Loop grid widget: posts, pages, products and custom post types, with order, category filter and custom fields.
- Large classes now load only when needed.
- Fixed Save turning a global section into a private copy that stopped following the original. Pages saved that way before keep their copy: delete the section and insert it again.
- Fixed inserting a global section writing the word "undefined".
- Fixed replacing a section with a global one dropping its wrapper in the canvas.

Notes: components saved before 12.0.0 need saving once more for per-page text. Class changes are saved immediately and are not covered by Undo. Items added inside a component are placed beside it instead.

## 11.1.0

- Layers updates only the rows that changed. Editing a large page with Layers open is much faster.
- 2 and 3 column rows stack on phones, including rows on existing pages.
- Tabs: a tab set nested inside another no longer resets the outer one. Added screen reader roles and arrow keys.
- Images chosen in Gallery, Slider and Portfolio widgets get WordPress responsive sizes. Choose the images again on existing widgets to get this.
- Gallery and Image elements load lazily; the Gallery element adapts to narrow screens.
- Latest posts loads its thumbnails in one batch. The lightbox supports swipe.
- Fixed Save sometimes reporting that the canvas is still loading after it had loaded.
- Layers no longer inserts element ids from page markup as raw HTML.

## 11.0.0

- Add responsive grid, service cards, room collection, plan comparison and meter chart in Studio.
- Configure columns, gap, padding, hover, filters and batch size. Post filters use the first category. Load more reveals existing HTML.
- Tools includes SEO preview and widget library preferences. Presets, hidden categories and frequently used shortcuts are browser local.
- No new external dependencies. Existing widgets remain available.

## 10.0.0

- Add 16 Studio widgets and widget settings in the editor. Render only matching public assets. Use native video, scrolling, dialogs, details and WordPress queries.


## 9.0.0

- Rework the editor with a searchable Add panel, selection inspector, Library and Tools. Fix the link controls on selection.
- Add dynamic text, device visibility, hover effects and form widgets. Load libraries and layers on demand.


## 8.9.0

- Resolve destination links after homepage and parent selection for both SiteMirror formats. Refresh WordPress rules and use the dedicated sitemap URL.
- Add six responsive sections, keyboard insertion, grouped search rendering and bounded history.


## 8.8.0 - Resume exports and retry failed files

- Save progress on pause or cancellation and resume while the working files remain available.
- Retry missing pages and assets using the successful captures. Keep earlier completed downloads.
- Copy eligible local images and static resources directly in Automatic mode.
- Open export settings from dashboard shortcuts and require a matching ZIP type on import.

## 8.7.0 - Recent activity, image transfers and layout fidelity

- Added separate dashboard shortcuts and an always-visible format choice on the export screen. Both tools now show their history below the controls.
- Verify matching public images in the WordPress uploads directory with SHA-256 before skipping a browser upload. Keep the normal transfer for different files. Preserve capture positions across large image batches.
- Preserve stylesheet references, root attributes, layout direction and stylesheet order. Prevent default WordPress theme styles from overriding restored layouts on new SiteMirror migrations with the original layout option.

## 8.6.0 - Dashboard and faster browser exports

- The dashboard groups export, import, URL cloning, history and nine management tools. Site discovery only runs when needed.
- Browser capture can read up to three approved files in parallel and submit up to three checked blocks at once. ZIP and download verification stay enabled.

## 8.5.0 - Simplified export and verified downloads

- Added one-click HTML export, optional settings, searchable page selection, export history and repair. Simplified ZIP import and URL selection.
- Added per-entry CRC verification and checked, retried download parts for supported browsers. Retained standard downloads and compatible 8.4 jobs.
- Fixed removal of completed exports on filesystems that require closed handles.

## 8.4.1 - WordPress upload package

- Use the existing plugin folder and entry file, with explicit directory records and the main plugin PHP file first.
- Include a single plugin in the ZIP for the WordPress upload form. Export and import behavior is unchanged from version 8.4.0.

## 8.4.0 · Public capture and static export

- Added automatic same-origin anonymous browser recovery when the WordPress server request is denied. Logged-in, password and challenge responses are excluded. Added private diagnostics for failed jobs.
- Counted the routes left after deduplication and visibility checks. Verify the frozen list before committing the archive. Progress now separates successful and failed pages, collection, rewriting and packaging.
- Added a clean static website option alongside the paired WordPress package. Both keep the audit report separate. Asset names include a short collision-resistant suffix.
- Preserved nested slugs, Unicode filenames, tracking parameters, fragments and page-ID aliases. Unified public paths for canonicals, social metadata, hreflang, schema, sitemap and machine-readable indexes.
- Moved search and SEO preparation to individual rewrite steps. Streamed search entries, bounded retries and reduced checkpoint writes. Compressed text and checked the finished ZIP.
- Fixed directory-index links during paired import. Retained the manifest root for selected pages, rewrote localized social images and protected unrelated imports during selected or incomplete migrations.

## 8.3.1 - PHP 8.0 Compatibility Hotfix

- Changed the plugin header requirement from PHP 8.1 to PHP 8.0.
- Changed the SiteMirror exporter activation guard from PHP 8.1 to PHP 8.0.
- Kept DOM/XML and ZIP extension requirements unchanged.
- Audited for common PHP 8.1-only language/runtime features; none are required by the current code paths.
- No migration, security, editor, navigation, or UI behavior was intentionally changed.

## 8.3.0 — Security hardening (production audit, phase 1)
- ZIP extraction now enforces limits on bytes actually written (total 1.5 GB, 256 MB/file; filterable). Central-directory sizes can be forged, so the preflight alone could not stop a ZIP bomb.
- Extraction fails closed if the ZIP preflight class is missing.
- Server-side-executable blocklist widened (pht, phpt, php2/6, inc, shtml, jspx, ashx, cfm, bat, cmd, jar, .env, .htpasswd, php.ini ...).
- Chunk upload/finalize now require `manage_options` (an import writes arbitrary HTML/JS into pages, so `upload_files` was an unfiltered_html bypass); `chunk_index` must be < `total_chunks`.
- SSRF: URL import, site discovery, single-URL import and the CSS isolator now use `wp_safe_remote_get` (blocks private IPs and unsafe redirects). `is_crawl_url_safe` checks all A/AAAA records. Escape hatch: `add_filter('ais_allow_private_fetch','__return_true')` for local dev.
- UI: new simple Home (3 big actions: Import Website, Export Website, Clone from URL) + a "More tools" grid; new "Clone from URL" screen; Import screen now shows only the ZIP uploader by default; sidebar reduced to Home / Import / Export / Clone / Edit Pages / More Tools; new unified indigo-violet theme (`assets/css/sm-ui.css`) applied to all SiteMirror screens incl. Export; responsive.
- Public form endpoint: per-IP rate limit (5 per 10 min, filter `ais_form_rate_limit`) and field length caps.

# AI Zone SiteMirror WordPress Pro - Changelog

## 8.2.0 - Authority-First Discovery, Real Navigation & Fast Import

- Replaced crawler-like route growth with an authority-first WordPress inventory. Published/indexable content and routes present in classic or block navigation are selected; unlinked archives/taxonomies are optional.
- Froze the route set before capture so hidden links, canonical alternates or utility endpoints cannot silently create extra pages.
- Upgraded SiteMirror manifest to schema v3 with authority score/reasons, menu membership, indexability, content signals, source navigation and source front/posts page URLs.
- Added manifest-first import planning. Non-authoritative, missing and blank/placeholder HTML is skipped before WordPress posts are created.
- Added safe compatibility filtering for schema-v2 packages: real WordPress objects and homepage-linked routes remain; unverified crawler-only routes are ignored.
- Exported classic menus and Full Site Editing `wp_navigation` structures; importer restores native editable WordPress menus where possible.
- Rewrites source navigation after target permalinks are final, including `href`, forms, data-link attributes and common quoted JavaScript route strings.
- Added target `/sitemap.xml` fallback plus `robots.txt` sitemap advertisement. Existing SEO-plugin sitemap handlers continue to win because SiteMirror only serves its sitemap on a 404.
- Restores original static front page and posts page when those routes exist in the imported package.
- Re-import cleanup moves older SiteMirror-managed pages from the same source into Trash so duplicates/obsolete routes do not remain published or pollute SEO.
- Exact-copy import no longer performs expensive JS menu inference or per-page media sideloading. Optional Media Library registration runs once after page creation.
- Simplified Import Site UI around one recommended ZIP workflow; advanced controls and alternate import methods are collapsed.
- Preserved the v8.1.2 managed-host chunk recovery and v8.1.1 safe mixed-ZIP filtering.

## 8.1.2 - Resilient Chunk Upload / Managed Hosting Fix

- Fixed `Chunk folder not found. Please upload the ZIP again.` during website ZIP imports.
- Replaced the old `uploads/plugin_temp_chunks/<session>/index.php` staging pattern with non-executable `uploads/ai-zone-sitemirror-staging/<session>/` workspaces.
- Chunk workspaces now use `index.html` only; no PHP/executable file is created in WordPress uploads.
- Chunk payloads are stored as locked `.smchunk` files and immediately verified for persistence.
- Client upload flow verifies that the server still has all earlier chunks before continuing.
- Added one automatic full-session recovery when a managed host/security layer clears the temporary workspace.
- Added two automatic retries for transient network failures per chunk.
- Finalization now returns structured recoverable error codes for missing sessions/chunks instead of only a generic re-upload message.
- All v8.1.1 static ZIP security filtering remains intact.

## 8.1.1 - Safe Mixed-ZIP Import Fix

- Fixed the false-positive import failure: `The ZIP contains executable/server-side files...`.
- Replaced reject-the-whole-ZIP behavior with a safe filtered extractor.
- PHP, PHTML, PHAR, CGI, shell, Python/Ruby, executable and server-config files are skipped before they can reach uploads.
- Static HTML/CSS/JS/images/fonts/media continue importing from mixed legacy exports.
- Added explicit detection for plugin/source archives that contain server-side files but no static HTML.
- Import success notices report skipped server-side files.
- Kept path traversal, symlink, archive size and compression-ratio protections.

## 8.1.0 - Simple Customer UI + Next-Level Visual Editor

- Reworked the everyday WordPress menu into the customer flow: **Dashboard → Export Site → Import Site → Edit Pages → Advanced**. Low-frequency screens stay registered but no longer crowd the sidebar.
- Dashboard now presents three guided actions only; migration diagnostics moved to Advanced.
- Made **Edit Pages** a first-class menu item with a searchable picker and cleaner page cards.
- Added an in-editor page switcher for imported pages, posts and popups, with an unsaved-change guard before switching.
- Added **Simple / Pro editor modes**. Simple is the default and hides code/history/navigator/spotlight/site-style/SEO complexity. Pro restores the full mature editor instantly without changing stored page markup.
- Simplified editor labels: **Edit / Add / Sections** for the core customer workflow.
- Added explicit **Saved / Unsaved / Saving** feedback beside the primary Save action.
- Added editor keyboard workflow: `Ctrl/Cmd+S` save, `Ctrl/Cmd+D` duplicate, `Alt+Up/Down` move, `Delete` remove and `Esc` deselect, while preserving existing undo/redo shortcuts.
- Added a keyboard-shortcuts dialog in Pro mode.
- Propagated Simple/Pro state into the page iframe: Simple mode hides raw HTML/code actions and advanced context-menu entries while preserving visual duplicate/delete and direct text/image/link editing.
- Existing export discovery, exact-copy import, SEO/AEO migration, redirects, AI-readable artifacts, media handling, responsive controls, sections, templates, history and repair systems remain intact.

## 8.0.0 - Unified WordPress Export + Import Engine

- Combined the SiteMirror WordPress static exporter and AI Site Importer Pro into one installable plugin, branded **AI Zone SiteMirror WordPress Pro** with **Powered by AI Zone** throughout the customer-facing UI.
- Added **automatic pre-export site discovery**. Public WordPress posts/pages/CPTs, the homepage/posts page, public post-type archives, taxonomy term routes and same-site menu routes are inventoried before the export starts. Users no longer guess a page count.
- Separated route discovery from the export safety budget. The engine can expand the inventory while scanning rendered pages and uses a 5,000-route shared-hosting safety ceiling rather than a user-entered page limit.
- Added a paired **SiteMirror package manifest** (`sitemirror-package.json`) carrying source routes, page hierarchy, WordPress object metadata, SEO metadata, hreflang, JSON-LD and semantic AI-readability signals.
- Added static migration artifacts: `sitemap.xml`, `robots.txt`, `llms.txt`, `sitemirror-ai-index.json`, local search index and route/hash audit data. SEO-facing canonicals/sitemap URLs use public routes such as `/about/`, never the ZIP implementation path `/about/index.html`.
- Importer now recognizes SiteMirror packages and restores page titles/slugs, page hierarchy, supported public post types, SEO plugin values (Rank Math / Yoast / SEOPress), new-domain canonical behavior and AI-readable page context.
- Added migration protection: when an exact route cannot be recreated on the target WordPress site, the old path receives an automatic **301 fallback** to the imported page instead of becoming a 404.
- Added a virtual `/llms.txt` on imported SiteMirror packages when no real `llms.txt` exists. This is an AI-readable discovery aid, not a ranking guarantee.
- Hardened ZIP imports with path-traversal, symlink, executable/server-file, file-count, expanded-size and compression-ratio checks before extraction.
- Changed remote SSL verification to remain enabled. Existing capability checks/nonces and private export workspaces remain in place.
- Simplified the admin experience: Dashboard focuses on **Export this WordPress site** and **Import a SiteMirror ZIP**; import defaults to Simple Mode; low-frequency editing/template/menu/popup screens remain available under Advanced.
- Preserved the mature importer features: exact-copy mode, local media, responsive optimization, templates, menus, forms, history, visual editor, repair tools and cache integration.

## 6.12.0 - Download media into the Media Library on URL import

- **New: "Download images & media into my Media Library" checkbox** on the
  Import from URL and Import Entire Website cards (ticked by default).
  When ticked, every image, video and audio file found in the imported page
  (`img src`, `srcset`, `video`/`audio`/`source`/`track`, `poster`,
  favicon links, CSS `url()` backgrounds) is downloaded into the site's own
  Media Library and the page HTML is repointed at the local copies - so the
  imported page keeps working even if the source site goes offline or
  deletes its files. Unticked, media keeps hotlinking from the source site
  as before.
- Safety-first by design: downloads use `wp_safe_remote_get` (refuses
  non-http(s) URLs and private IPs), each payload is verified to really be
  image/video/audio, files are capped at 8 MB, at most 30 files and a time
  budget per page (40s single import, 20s per page in batch mode). Anything
  that fails to download is left pointing at the source URL - one bad asset
  can never fail the import.
- The success message now reports how many media files were saved.

## 6.11.3 - Editor icons: real root cause fixed (SVG geometry wipe)

- **Fixed: editor icons invisible on imported pages - actual root cause.**
  v6.11.2 hardened colors but missed the real mechanism: the overlay's
  `all: initial` reset was wiping the SVG *geometry* itself. In SVG2 the
  geometry attributes (`d`, `x`, `y`, `cx`, `cy`, `r`, `width`, `height`,
  ...) are CSS properties, so `all: initial` reset them and overrode the
  presentation attributes - paths and rects lost all geometry and rendered
  as nothing. Only `<polyline>` icons survived because `points` is not a
  CSS property. (Proven with `getTotalLength() === 0` on the invisible
  shapes.) SVG shape elements are now excluded from the `all: initial`
  reset and get targeted hardening instead.
- Icon rendering also hardened to the maximum a stylesheet can do:
  ID+class selectors (`#ai-editor-floating-menu.ai-editor-ui`,
  `#ai-editor-text-toolbar.ai-editor-ui`) sit at (1,1,2), beating any
  page rule short of two IDs; the icon stroke color is pinned explicitly
  per surface instead of `currentColor`, so hostile `color` /
  `color-scheme` rules cannot turn strokes white through inheritance;
  button background/border/color get ID-scoped reinforcements so page
  `button` selectors (even `[attr]` ones) lose; hover tints (including
  the red delete and green image-button tints) keep working.

## 6.11.2 - Editor overlay SVG icons hardening

- **Fixed: editor icons rendering as solid triangles/blobs on imported
  pages.** v6.11.1 hardened the overlay buttons but missed the SVG
  *interiors*: a page stylesheet like `svg path { fill:#000; stroke:none }`
  turned the editor's stroke-based icons into filled triangles. All SVG
  descendants inside `.ai-editor-ui` are now locked to outline rendering
  (`fill:none`, `stroke:currentColor`, `stroke-width:2`, round caps/joins,
  all `!important`), so icons always draw correctly in the button's color.

## 6.11.1 - Editor overlay UI hardening (imported-page CSS fix)

- **Fixed: editor buttons/options turning black and unreadable when editing
  an imported page.** The visual editor's in-canvas UI (floating action
  menu, inline text toolbar, drop indicator) lives inside the same document
  as the edited page, so an imported site's own stylesheet could restyle it
  - generic `button` / `span` / `svg` / `*` rules (sometimes with
  `!important`) turned the editor's buttons black and hid their icons.
- The entire `.ai-editor-ui` overlay layer is now hardened: it resets to a
  clean slate (`all: initial`, killing inheritance from the page's
  `body` / `*` rules) and every overlay declaration carries `!important`,
  so page CSS can never win the cascade. `display` is deliberately left
  non-important because the JS shows/hides overlays through inline display
  styles. Overlay SVG icons get fixed sizing that page CSS cannot override.
- Page content itself is untouched - only the editor's own UI subtrees.

## 6.11.0 - Import Entire Website (crawl, select, import)

- **New: Import Entire Website.** Paste a website address and the importer
  crawls its pages (same website only - external links are never followed),
  shows every page it found with its title, and you tick exactly which pages
  you want. Selected pages are imported one by one through the exact-copy
  pipeline (pixel-perfect, scripts preserved) as drafts you can edit.
- Crawl controls: up to 25/50/100 pages, 1-3 levels deep, time-boxed so the
  request never hangs; non-page assets (images, PDFs, CSS/JS files) and
  WordPress internals (wp-admin, wp-json) are skipped automatically.
- Chunked batch import: 3 pages per request with a live progress bar and a
  per-page log (View / Edit links on success, reason on failure).
- Security: same-origin enforcement plus an SSRF guard that refuses
  private/reserved targets for both discovery and batch import.
- Shared `fetch_url_html()` helper now used by single-URL import, discovery
  and batch import alike.

## 6.10.0 - URL + single-file import, JavaScript preserved

- **New: Import from URL.** Paste any live page link - a Lovable, v0 or Bolt
  publish URL, a static export, anything on the web - and it is fetched and
  imported pixel-perfect in one click. Images, stylesheets and scripts keep
  loading from the source site, which is what keeps the copy identical.
- **New: Upload Single HTML File.** One self-contained .html file - the way
  ChatGPT, Claude and Gemini usually hand over a page - imported through the
  same exact-copy pipeline as ZIP uploads.
- **Fix (pre-release):** the URL and single-file import handlers called the new
  `import_exact_copy_html()` on the wrong class (`AI_Site_Importer_Admin`
  instead of `AI_Site_Importer_Parser`), which caused a PHP fatal on both
  paths. Both handlers now instantiate `AI_Site_Importer_Parser`, the same
  bridge the ZIP importers already use.
- **JavaScript is no longer stripped.** Exact Copy mode (ZIP, URL, single
  file) now keeps page scripts: vanilla JS, sliders, counters, forms, module
  scripts. Only Next.js framework payloads are removed - those can never run
  without their React runtime anyway. The block parser gained a `keep_scripts`
  option for the same.
- Both new import methods create the page as a **Draft** by default; the URL
  importer reports success with View / Edit links instead of failing silently.

## 6.9.2

- **Fix:** the centred device switcher could slide underneath the Undo/Redo
  buttons when the page title was long. The header is now a 3-section flex row
  (title | switcher | actions) with the switcher centred in the free space, so
  overlap is impossible. Below 1600px the toolbar buttons turn icon-only
  (tooltips still explain them); the page URL truncates with an ellipsis.

## 6.9.1

- **Fix:** the "Test Mode" toolbar button kept reverting to its old "Preview Mode"
  label after toggling - the off-state label is now "Test Mode" for good. Also
  busts cached editor JavaScript from 6.9.0.

## 6.9.0 - Visual editor UX overhaul

- **Toolbar cleaned up:** "Preview Mode" is now "Test Mode" and "Preview" is now
  "View Live" - the two no longer read as the same button. "WordPress" is now
  "WP Editor".
- **Device switcher moved to the top bar:** Desktop / Tablet / Mobile now sits
  centred in the editor header (the standard spot), freeing the whole sidebar
  for panels. Icon-only on narrow screens.
- **Sidebar tabs renamed:** "Styles" -> "Design" (the selected element),
  "Add Elements" -> "Elements", "Global Styles" -> "Site Styles" (colours and
  typography for the whole site). No more Styles vs Global Styles confusion.
- **Plain-English hints:** the Elements and Sections tabs open with a one-line
  explanation of what each tab is for.
- **Clearer code groups:** "Insert Section from Code" -> "Add HTML Section",
  "Edit Whole Page Code" -> "Edit Page HTML".
- **"Blank Section":** the empty LAYOUT section element is now called
  "Blank Section" so it no longer collides with the prebuilt Sections library.
- **Admin menu:** the "Pages" submenu (add-page tools) is now "Add Page" - it
  never was the page list, which lives under "Visual Editor".

## 6.8.0 - Admin UX overhaul (Templates screen)

- **Unified Blog card:** the three scattered blog controls ("Blog Templates",
  "Blog Article Template", "Single Post Design") are now one "Blog" card with
  two clearly-labelled subsections - "Blog listing pages" and "Individual blog
  posts" - one form, one orange save button.
- **No more duplicate blog slots:** the "Blog Post" and "Blog / Archive Listing"
  slot pickers are removed from the Site Templates card; they live in the Blog
  card now, next to the designs they override.
- **Diagnostics tucked away:** the Template Diagnostics panel is collapsed by
  default and auto-opens only when something is actually broken.
- **Consistent buttons:** all plugin form buttons use the orange `.submit-btn`
  style; no more mixed WordPress-blue buttons.
- **Version in footer:** every admin screen now shows the running plugin version
  next to the author credit.
- **Clearer screen order:** Site Templates, Blog, Global Header & Footer,
  Diagnostics.

## 6.7.1

- **Critical fix:** 6.7.0 shipped with a PHP parse error in `card_article_template()` (a missing `endif;` for the article-template card) that caused a fatal error on every page load. Fixed, and every PHP file in the plugin is now validated with a real PHP parser.

## 6.7.0

### Section Library (new)

- A **Sections** tab in the visual editor with 15 premium, fully responsive
  sections: Split Hero, Centered Hero, Logo Strip, Stats Band, Testimonials,
  Features Grid, Services List, Image + Text Split, How It Works, Team Grid,
  Pricing Tiers, FAQ Accordion, CTA Banner, Contact Split and Newsletter Band.
- Search across the library, preview any section full-size before inserting,
  and place it before/after/inside the selected element or at the end of the
  page. Inserted sections are ordinary editable elements: insertion is
  undoable and the section's stylesheet is merged into the page CSS once,
  deduplicated by marker.

### Form Builder (new)

- The Contact and Newsletter sections ship with **working forms**: required
  validation in the browser, AJAX submission with no page reload, and clear
  inline success/error messages.
- Submissions are protected by a nonce, a honeypot field and a submit-time
  trap; every entry is stored and listed on a new **Form Entries** admin
  screen (filter by form, bulk delete) and emailed to the site admin with a
  Reply-To header. No external service required.
- `[ais_form id="contact"]` renders a default working form anywhere.

### Global Sections (new)

- Select any section on a page and **save it as a global section**, then
  insert it on other pages. Editing the global updates every page at once;
  each page stores only a lightweight placeholder, so the stored copy stays
  the single source of truth. Detach any instance to make a local copy.

### Version History (new)

- A **History** button in the editor toolbar: every save snapshots the
  page's content, head/CSS and responsive CSS (last 25 kept, unchanged saves
  skipped). List versions by date and author, preview any version, and
  restore it - restoring snapshots your current work first, so a restore is
  itself undoable.

### Performance Pack (new)

- New **Performance** settings screen with four conservative, safe-by-default
  optimizations: lazy-load images (`loading="lazy"`, skippable per image
  with `data-no-lazy`), minify the plugin's own CSS output, preconnect
  Google Fonts when a page uses them, and disable WordPress emoji assets.

### Cloud Template Library (new infrastructure)

- The Sections tab gains a **Cloud Library** group: point it at a remote
  JSON catalogue URL to fetch, cache (12h) and insert remote sections, with
  schema validation, per-template download and graceful offline/error
  states. The endpoint is empty by default - the built-in library always
  works offline. (No live marketplace ships with the plugin.)

## 6.6.0

### One product name everywhere

- The plugin is now called **AI to WordPress Converter** in every
  user-facing surface: the Plugins screen, the admin menu, settings and
  editor headings, and HTML/CSS comments. The old "AI Site Importer Pro" /
  "AI to WP Converter" variants are gone. Internal class names, constants
  and the text domain are unchanged, so nothing breaks.

### Blog templates (new)

- The built-in Blog / Archive Listing template is no longer a single plain
  design. Four ready-made designs ship with the plugin and the active one
  is picked on the Templates screen, each with a live preview rendered from
  the real design stylesheet: **Classic Cards** (the imrankhadim.com look -
  card grid with featured images), **Magazine** (latest post featured large,
  the rest in a two-column grid), **Minimal List** (text-first rows, no
  images), and **Editorial** (numbered rows, alternating images, oversized
  headlines).
- Every design lists the site's real posts through the existing
  `{{ais_post_list}}` / `{{ais_pagination}}` tokens; only the look changes.
  Styles are scoped so they can never leak into the shared header/footer,
  and they follow the built-in template palette when one exists.

### Head ordering

- `wp_head()` now prints right after the page's own `<head>` content, so
  the document `<title>` and every SEO plugin's tags (Rank Math et al.)
  come before the plugin's own stylesheets - the order validators and
  search engines expect. The plugin's styles moved after `wp_head()`, which
  also means they win the cascade over anything enqueued through the hook.
  The shared header/footer styles still print before the page's own
  stylesheet, so a page that brings its own header rules keeps winning.

### SEO consistency

- The robots tag on noindex routes (404, search, maintenance, coming soon)
  now matches Rank Math's format:
  `<meta name="robots" content="noindex, follow, max-image-preview:large" />`.

### Proactive health warning

- The shared header/footer diagnostics no longer wait for someone to open
  the Templates screen. When the stored parts look broken, every admin now
  sees a dismissible warning with the findings and a one-click link to the
  repair tools. Dismissing is keyed to the exact issue set, so new problems
  surface the notice again on their own.

## 6.5.2

### Editor fixes (found in live QA on 2026-09-29)

- Navigator row clicks now select the element. The `select` action had no
  handler in the canvas, so clicking any Navigator row silently did nothing -
  and worse, every click pushed a junk entry onto the undo stack. Selection
  is not a mutation, so it no longer touches history. The Page (body) node
  is now selectable directly from the Navigator, not only via the breadcrumb
  "Select parent" button.
- The Content tab no longer offers Link URL / new-tab / nofollow fields for
  `<details>` and `<summary>` elements, where a link would break the native
  disclosure behaviour.
- The Save button no longer claims "You have unsaved changes" on initial
  editor load; the dirty state resets when the canvas announces readiness.

## 6.5.1

### Rendering and routing

- Unpublished pages (Draft, Pending, Private) are never served to the public
  anymore. The renderer used to bypass the post-status check on template
  routes and serve Draft pages with HTTP 200; it now refuses them and falls
  back to the built-in design or WordPress's default handling. Editors keep
  access through edit mode, template previews, and WordPress previews.
- Template-slot noindex no longer leaks onto a template page's own permalink.
  `noindex` is now emitted only for special route rendering (404, search,
  maintenance, coming soon). The "Keep template pages out of Google" toggle
  and its supporting code were removed - the behaviour it produced was the
  reported bug, not an intentional feature.
- Template auto-detection no longer claims pages created with "New Page from
  Code" (e.g. a page literally named "blog"), which was one source of the
  stray noindex.
- Assigning a template slot no longer force-publishes its page. An
  unpublished slot page falls back to the built-in design on its route, and
  the Templates screen tells the admin which templates still need publishing.
- Public renders now run `wp_head()` (with theme assets stripped) and
  `wp_footer()`, so SEO plugins, Customizer CSS, and wp_head-dependent
  plugins work on imported pages. When a supported SEO plugin is active its
  output is used; the stored SEO fallback is kept only when none is active.
- Stray `<title>` and `<base>` tags inside body markup are stripped at render.

### Saving

- Save no longer hangs silently. The editor canvas announces readiness, the
  Save button refuses to fire into an unloaded frame, a 15-second watchdog
  reports a non-responding canvas, and the AJAX request itself times out at
  60 seconds with a clear message. Your edits stay in the editor so nothing
  is lost.
- Pasting a full HTML document into the code tab no longer drops its
  `<head>`: the head travels with the save and is merged into the stored
  head (page CSS replaced by id, singleton tags replaced not duplicated,
  everything else appended once). Repairs (stray `</style>`, unclosed
  comments) are reported in a notice instead of failing the save.
- The save now always carries the page CSS that is live in the editor head
  at save time, not just after a full-document paste - CSS changes can no
  longer be silently dropped by "Save Page".
- Undo/redo snapshots now include the page CSS block, and whole-page code
  replacement snapshots before the head merge, so undoing a paste restores
  the previous CSS as well as the body.
- Content that already carries block delimiters is saved as-is instead of
  being buried inside another `wp:html` wrapper.
- Editor assets (`editor-iframe.js` and friends) can no longer persist into
  saved page markup, saved heads, or shared header/footer records - they are
  stripped both in the editor and server-side.
- "New Page from Code" now creates Draft pages (was Published), joins the
  primary site session instead of an isolated `manual_*` session, strips
  editor assets from inherited head markup, and links to an authorised
  preview URL in its notice.

### Visual editor

- `<body>` is now a real Page node: selectable in the canvas and the
  Navigator (labelled "Page"), styled through the normal controls, but
  protected from delete, duplicate, move, drag, rename, hide, and lock.
  Page styles are stored in the managed stylesheet at desktop, tablet, and
  mobile breakpoints, so full-bleed backgrounds and page-level typography
  finally persist.
- Device switching in the style panel now shows each breakpoint's managed
  values for the selected element (inherited desktop values shown dimmed),
  and tablet/mobile edits are handed from inline styles to the managed
  stylesheet instead of fighting it.
- Undo/redo snapshots now cover body HTML, managed responsive CSS, and the
  pending pasted head together, and style changes snapshot before the
  mutation instead of after.
- Clicking a `<summary>` toggles its `<details>` natively again and selects
  the widget; the summary itself is no longer draggable.
- Duplicate script initialisation (the same `editor-iframe.js` running twice)
  is guarded against.
- Pages that were never imported show a clear "unsupported page" message in
  the visual editor instead of a dead save button.

### Responsive optimizer

- The auto-optimizer's CSS now lives under its own meta key
  (`_ai_site_importer_optimizer_css`). It used to share the editor's
  `_ai_site_importer_responsive_css`, so enabling the optimizer wiped the
  user's deliberate device styles and vice versa. Old optimizer output is
  still recognised for display.
- The optimizer's generic rules now skip elements the visual editor manages
  (`:not([data-ais-id])`), so auto-generated fixes can no longer clobber
  deliberate per-element styling.
- The duplicate frontend emission of the responsive CSS is gone.

### Shared header/footer and repairs

- Header adoption searches the selected page first, then the rest of the
  import, and rejects breadcrumb/pagination navigation mistaken for headers.
- The previous header/footer revision is kept and can be restored.
- New Repairs tools: link isolated `manual_*` pages into the primary
  session, reset shared-parts linkage, restore previous revisions, and run
  diagnostics.
- One-time 6.5.1 migration on `admin_init`: clears template slots pointing
  at code-created pages, moves `manual_*` pages into the primary session,
  and drops breadcrumb-like stored headers so a valid header can be adopted.

### REST API

- Block-editor REST detection is narrowed to actual write routes, and
  programmatic markup updates without block serialisation are allowed
  (filterable via `ai_site_importer_allow_rest_markup_update`).
