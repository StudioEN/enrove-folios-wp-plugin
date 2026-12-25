=== Enrove Folios – Ebooks, Proposals, Microsites & Landing Pages ===
Contributors: studioen
Tags: ebook, proposal, landing page, newsletter, pdf
Requires at least: 5.9
Tested up to: 7.2
Requires PHP: 7.1
Stable tag: 1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Make an ebook, client proposal, newsletter or landing page in the block editor, each with its own design. Your site keeps its theme.

== Description ==

An ebook, a client proposal or a landing page rarely looks right inside your site's theme. So it ends up as a PDF that is hard to read on a phone, or in another tool you pay for every month.

Enrove Folios lets you make it in WordPress. Write in the block editor you already know, pick a design made for that kind of document, and publish it on your own site. Your site's theme does not change.

Each one is called a **folio**: a set of pages with its own theme, cover and menu.

= What you can make =

* **An ebook or guide**, with a cover, numbered contents, pull quotes and references.
* **A client proposal**, with blocks for scope, pricing, timeline, case studies and team. Put a password on it if it is private.
* **A newsletter issue or a magazine**, with a page for each story.
* **A landing page or a microsite** of a few pages with its own menu, using a different WordPress theme from the rest of your site.
* **A portfolio**, with your selected work and a page about you.

Start from a finished example and write over it, or copy in posts and pages you already have.

= Read it online, or save it as a PDF =

A folio is made of real web pages, so it fits a phone as well as a desktop. When someone wants a file, **Save as PDF** puts the whole folio in one document, with its cover, a contents page and text you can select. You choose, folio by folio, whether readers get the button. Save as PDF is for the five built-in folio themes.

= Use a different theme for one landing page =

Choose any WordPress block theme installed on your site for a folio, without activating it. The landing page gets its own name, logo, menu, colors and fonts, and the rest of your site stays as it is. There is no second WordPress install to look after. Needs WordPress 6.6 or later.

= What you get =

* **Five built-in folio themes:** Enrove eBook, Enrove Proposal, Enrove Newsletter, Enrove Magazine and Folio Starter.
* **Sample content** for every folio theme, and ready-made landing page and microsite starters for WordPress themes.
* **Customize with a live preview:** try fonts, and on a WordPress theme its style, colors, header and footer, beside the real pages at desktop or phone size. Readers see nothing until you save.
* **Import posts and pages:** copy what you have already written into a folio. Classic editor posts are converted to blocks on the way in.
* **Password protection**, with a page styled to match the folio.
* **Your own fonts:** add any Google Fonts family or upload your own files. Both are served from your site.
* **Your own web address:** folios live under a path you choose, for example `/folio/your-title/`.
* **Tools for more than a few:** collection tags, quick edit and duplication.

= Privacy =

Enrove Folios collects nothing: no analytics, no usage tracking, no telemetry, and nothing is ever sent to StudioEN. Settings → Privacy lists every request the plugin makes. There are two, and both are described under External services below. A folio on a WordPress theme also runs that theme's own code, and what the theme loads from other companies, if anything, is up to the theme.

== External services ==

This plugin uses two third-party services. Neither receives anything about your site's content or your visitors beyond what is described here.

= Google Fonts =

Folio themes set their type in open-licence fonts from Google Fonts. Folios never load them from Google: they are served from your own site, so your readers' browsers do not contact Google. An administrator fetches them by pressing **Download Fonts** on Enrove Folios → Settings → Fonts, or **Download fonts and photos** beside a folio on its Customize tab, whose **Options** open the same choice as a dialog. That sends one request per font family to `fonts.googleapis.com` and one per font file to `fonts.gstatic.com` (about 110 files, 4 MB) from **your server**. Google receives your server's IP address and the names of the fonts requested. Nothing is fetched until one of those buttons is pressed, and until then folios use system fonts. The fonts are then served from your own uploads folder.

An administrator can also add another Google Fonts family with **Add a Font** on the same tab, or under a folio's font pickers. Searching for a family sends nothing anywhere, as the list of families ships with the plugin. Pressing **Add font** fetches that one family in the same way, from your server: one request to `fonts.googleapis.com` and one per font file to `fonts.gstatic.com`. Uploading a typeface's own files sends nothing to anyone.

* Terms of service: https://developers.google.com/fonts/terms
* Privacy policy: https://policies.google.com/privacy

= Pexels (sample photos) =

Theme covers and the photos in sample content come from Pexels. Their licence does not allow them to be packaged with the plugin, so the plugin does not include them. An administrator can fetch them by pressing **Download Photos** on Enrove Folios → Settings → Imagery, or with the same button beside a folio. That sends one request per photo (46 in total, about 4 MB) from **your server** to `images.pexels.com`. Pexels receives your server's IP address and the addresses of the photos requested. Nothing else is sent, no account or API key is involved, and nothing is fetched until one of those buttons is pressed. The photos are then served from your own uploads folder.

The developers choose these photos with the Pexels API (`api.pexels.com`), their own API key and a curation script. None of these is part of the released plugin, so the released plugin never contacts the Pexels API.

* Pexels licence: https://www.pexels.com/license/
* Terms of service: https://www.pexels.com/terms-of-service/
* Privacy policy: https://www.pexels.com/privacy-policy/

== Installation ==

1. In your WordPress admin, go to Plugins → Add New Plugin and search for "Enrove Folios", or upload the ZIP with Upload Plugin.
2. Activate the plugin.
3. Go to **Enrove Folios** and choose what you want to make: an ebook, a proposal, a landing page and more. Look through the finished example, then press **Create draft**.
4. Write over the example, then press **Publish**.
5. Optional: press **Download fonts and photos** on the folio's **Customize** tab to see it in its own fonts, with its photos. You can also do this later from **Enrove Folios → Settings**, under Fonts and Imagery.

== Frequently Asked Questions ==

= Can I use a different theme for one page? =

Yes. Make the page as a folio and choose another theme for it: one of the five folio themes, or a WordPress block theme installed on your site. To move an existing page, use Import posts and pages, which copies it into a folio. The original page stays where it is.

= How do I make an ebook in WordPress? =

Go to Enrove Folios → Add New Folio, choose Enrove eBook and tick the sample content box. You get a short book with a cover and chapters, ready to write over. Each chapter is a page in the block editor. Publish it to read online, and use Save as PDF when you need a file.

= Can I send a private proposal to a client? =

Yes. Set a password for the folio in Quick Edit on All Folios, then send the client the link and the password. The proposal's pages stay behind the password too.

= Does it work with my page builder? =

Folios are written in the block editor. Layouts made with a page builder are not carried over when you import a page, and the import dialog tells you before you add it.

= Does a folio use my site's theme? =

No, each folio has a theme of its own. On a folio theme it is a standalone page that looks the same on any site. On a WordPress theme it uses the theme chosen for that folio. Your site's theme still controls the rest of your site.

= Can a folio use a WordPress theme? =

Yes, on WordPress 6.6 or later. The theme must be a block theme installed on your site, and it does not need to be active. An administrator allows it by choosing it for a folio, or on Enrove Folios → Themes, under WordPress themes. After that, anyone who makes folios can choose it. Older "classic" themes cannot be used, and Save as PDF is for folio themes only.

= What happens if I delete a WordPress theme that a folio uses? =

The folio needs that theme to stay installed and allowed. Without it, readers see a notice instead of the folio, and All Folios marks the folio. Nothing in the folio is lost: install the theme again, or choose another one for the folio. If you stop allowing a theme on Enrove Folios → Themes, its published and scheduled folios go back to draft, and you can pick their new theme there.

= Why are there no photos in the sample content? =

The sample photos come from Pexels, whose licence does not allow them to be redistributed inside a plugin. Press Download Photos on Enrove Folios → Settings → Imagery and the plugin fetches this site's own copy. Sample folios pick the photos up once they have been downloaded. In a magazine or newsletter made on 1.0 or earlier, that leaves out each page's featured image, so choose one yourself or create the sample again. A sample folio made before 0.7.0 has no photos to pick up.

= Can I make my own folio theme? =

A folio theme is a small folder with a manifest, a cover template, a page template and a stylesheet. The full specification and a step-by-step playbook are on Enrove Folios → Themes, under the Spec and Playbook tabs. Installing a folio theme of your own is not possible yet; support for third-party folio themes is coming soon.

= Why do my folios use system fonts? =

The theme fonts have not been downloaded to your site yet. Press Download Fonts on Enrove Folios → Settings → Fonts. Folios load their fonts from your own site rather than from Google, so readers are never sent to a third party.

= Can I use my own fonts? =

Yes. On Enrove Folios → Settings → Fonts, or under a folio's font pickers, **Add a Font** adds any Google Fonts family, or takes a typeface's own files: one WOFF2, WOFF, TTF or OTF file for each style. An added font appears in every folio's Primary font and Secondary font pickers.

Fonts are licensed, and you are responsible for the licence of any typeface you upload. Its licence must allow it on a website, and in PDFs made from your folios, which embed the font. A desktop licence often does not. Enrove Folios asks you to confirm this when you upload, and does not check licences. Google Fonts families are open-licensed and need no such confirmation.

= Which browsers can save a folio as a PDF? =

Saving as a PDF uses your browser's own print window, so nothing is sent anywhere and no PDF is stored on your site. Chrome and Edge give the full layout, with page numbers in a clean footer. Firefox 126 or later gives the same layout. Safari keeps a white margin around the cover, leaves the page numbers out of the contents page, and adds page numbers only if you turn on Print headers and footers.

= Where do folios live on my site? =

Under a base path, `/folio/` by default. You can change it on Enrove Folios → Settings → Routing.

= Where can I get help? =

Post in the plugin's support forum on WordPress.org, or email enrove@studioen.us. To report a security problem, please email rather than posting it publicly.

== Screenshots ==

1. Choose what to make.
2. Look through the finished example before you create a draft, here a proposal.
3. Customize a folio beside a live preview, here a landing page on a WordPress theme.
4. A folio theme's own blocks in the page editor.
5. The WordPress themes installed on your site, and which ones folios may use.
6. Settings, where you add your own fonts.

== Changelog ==

= 1.1 =
* **Start from a finished example.** With no folios yet, the plugin asks what you want to make: an ebook, a proposal, a landing page, a newsletter, a magazine, a microsite or a portfolio. Each opens as a full-screen preview, and nothing is made until you press **Create draft**.
* Overview and All Folios are one screen, with the examples in a row above your folios.
* All Folios is easier to use with many folios: choose how many to show per page in Screen Options, and filter by collection from one menu. It and a folio's Pages tab are laid out for a phone.
* Customize offers the theme fonts and sample photos beside the folio, and one press downloads both.
* A folio's **Feature image** now shows on its cover. A published folio that has one starts to show it, in its PDF too.
* Deleting a folio permanently now deletes its pages with it, and All Folios asks first. A folio in the trash keeps its pages until WordPress empties the trash, after 30 days by default. That includes folios already in the trash.
* A cover without a photo shows a picture in place of a gradient. People who can edit a folio also see where a missing logo would go; readers never do.
* Choosing a WordPress theme for a folio allows it, if you may allow themes. You no longer visit the Themes screen first.
* Security: WordPress's oEmbed address no longer gives out the titles and authors of pages in a private or password-protected folio.
* Fixed: sample content showed broken images before the photos were downloaded, and magazine and newsletter pages made before then never got their featured images.
* Fixed: **Apply** under a list did nothing, and a bulk action on a later page went back to the first.
* Fixed: scheduled folios and pages had no status link, and a folio's page count opened Setup instead of Pages.
* Fixed: searching, choosing a collection or duplicating a folio dropped the theme filter.
* Fixed: closing the Add New dialog with Escape as it opened could leave the screen unresponsive.
* Fixed: Enrove Magazine's text touched the left edge in windows from 1025 to 1247 pixels wide.
* Fixed: on a site set to a time zone west of Greenwich, a proposal showed the day before the date chosen for it.
* Fixed: Enrove eBook's cover image did not fit the window, and repeated in a large one.
* Fixed: a pause while typing a collection tag made a tag from half its name.

= 1.0 =
* A folio can use a WordPress block theme installed on your site, while the site keeps its own. It shows its own name, logo and menu, and can have its own style, colors and fonts. Needs WordPress 6.6 or later, and an administrator chooses which themes folios may use.
* Start a folio on a WordPress theme blank, as a **landing page** or as a **microsite**, or from existing posts and pages.
* **Customize**, a new tab in the folio editor, shows the folio's design settings beside a live preview, at desktop or phone size. Nothing changes for readers until you press Save. A folio's fonts moved there from Setup.
* **Add a Font**: add any Google Fonts family, or upload a typeface's own files, on Settings → Fonts or in a folio's Customize tab. Both are served from your own site.
* Download Fonts and Download Photos show their progress, and Settings → Fonts is simpler.
* Security: saving a password-protected folio in the folio editor no longer removes its password. If you use folio passwords, check them in Quick Edit on All Folios after updating; one already removed is not brought back.
* Security: the REST API no longer gives out the details of a password-protected folio, such as client and contact names, to people who cannot edit it.
* Fixed: the second and later pages of All Folios and of a folio's Pages tab could not be opened.
* Fixed: a quotation mark in a revision note could wipe a folio's revision history, and saving a folio dropped backslashes.
* Fixed: some images in sample content showed as invalid blocks in the page editor. Sample folios made on an earlier version keep them, so create the sample again.
* Fixed: the plugin stopped with a parse error on PHP 7.1 to 7.4.

= 0.7.0 =
* Save a folio as a PDF: **Save as PDF…** in the folio editor's Copy link menu, or on All Folios, opens the whole folio as one document in your browser's print window, with its cover, a contents page and real, selectable text.
* **Let readers save as PDF**, under Publishing in the folio editor, adds a Save as PDF button to the folio's contents menu. It is off by default, and a reader only ever gets what they could already read.
* Fixed: a Button block's label was unreadable in every theme that colours the links in its page body, and so was the button of Enrove Proposal's call-to-action block.
* Fixed: Enrove Proposal had no style for code blocks.
* Fixed: Enrove Newsletter's contents panel cut off a long list on a short window.
* Fixed: Enrove Proposal's pages were wider than a phone's screen.
* Fixed: sample content had no photos on a site installed from WordPress.org. A sample folio made on an earlier version keeps its empty images, so create it again.

= 0.6.0 =
* Make folios from posts and pages you already have: **Import posts and pages** (in the folio editor's Add Page menu) copies them into a folio as draft pages, and **Import posts and pages…** in the theme picker starts a new folio from them.
* Posts written in the classic editor are converted to blocks on the way in, so their paragraphs, headings, captions, galleries and embeds come across and their headings appear in the folio's "On this page" list.
* The dialog says what will not come across before you add a post: a page builder's layout, shortcodes, or a password. A post already in the folio is marked and can't be added twice.
* You can copy only posts and pages you could already edit.
* The folio editor's header menus look and behave like the block editor's, and every Enrove dialog has the same header.
* Fixed: Enrove eBook, Magazine, Newsletter and Proposal garbled headings with accents or other non-English characters ("Café" showed as "CafÃ©").

= 0.5.1 =
* First release on WordPress.org.
* Folios load their fonts from your own site, never from Google. Download them once from Enrove → Settings → Fonts, or use system fonts.
* A setup dialog the first time an administrator opens an Enrove screen offers the theme fonts and sample photos, and a Reset tab on Settings starts over.
* Covers without a photo show a soft gradient in the theme's colours.
* No "Powered by" credit appears on folios.
* Installing themes from a .zip is removed; support for third-party themes is coming soon.
* A folio page's block inserter offers only the blocks its theme styles, and the site's WordPress theme no longer leaks into folios or the folio page editor.
* A folio's pages go live with it. While a folio is unpublished, its pages can't be published; unpublishing a folio returns its live pages to draft, and publishing it again brings them back as they were.
* Publish and Unpublish in the folio editor ask first, and say how many pages change with the folio.
* A page unpublished in a published folio leaves the folio's navigation for everyone, its editors included.
* Security: Contributors submit folios for review instead of publishing them, can open only folios they may edit, and can no longer add pages to other people's folios.
* Security: a published page of a private, password-protected or unpublished folio is no longer readable through the REST API, feeds, searches or the sitemap.
* Folio covers show a logo only when you choose one; the Enrove wordmark is no longer added by default.
* Folios have a page title, and Contributors no longer see other people's private folios in All Folios.
* Fixed: duplicating a folio or starting one from sample content no longer drops backslashes from block settings.
* Fixed: the folio editor fits a phone, and its remaining messages can be translated.
* Fixed: Enrove Magazine now honours a folio's font choices.
* Fixed: the folio page editor's content ran edge to edge on sites with a block theme.

= 0.5.0 =
* Change theme in the folio editor uses the same dialog as choosing a theme for a new folio.
* Switching a folio's theme asks first when the new theme would hide blocks or proposal details, and nothing is applied until you press Switch theme.
* Removing a theme on Enrove → Themes asks on a second screen of the theme's dialog, with a count of the folios that use it.
* The folio editor's header shows Preview, Save, Publish and Copy link on every tab. Save is greyed out when there is nothing to save.
* Copy link on a draft folio copies the preview link until the folio is published.
* Publishing a folio no longer clears its collection tags.
* With reduced motion on, the Add New dialog no longer blocks clicks after it closes.

= 0.4.0 =
* Sample photos are downloaded on request (Settings → Imagery) instead of being bundled.
* Published folios are served with HTTP 200 instead of 404.
* Security: headings in the eBook, Magazine and Newsletter themes can no longer inject markup.
* Sample content works on PHP 7.1 and 7.2.
* CHANGELOG.md in the plugin folder has the full history.

== Upgrade Notice ==

= 1.1 =
Security fix: oEmbed gave out page titles and authors from private or password-protected folios. Deleting a folio now deletes its pages, and a folio's Feature image now shows on its cover. Also: start from a finished example, and All Folios works on a phone.

= 1.0 =
Security fixes for password-protected folios: saving one removed its password, and the REST API showed its details. Check your folio passwords on All Folios after updating. Also new: WordPress block themes for folios, a Customize tab with live preview, and your own fonts.

= 0.7.0 =
Save a folio as a PDF through your browser's print window, and offer readers the same from the folio's contents menu. Sample content gets its photos back.

= 0.6.0 =
Make folios from the posts and pages you already have, with classic-editor posts converted to blocks on the way in.

= 0.5.1 =
Security fixes: Contributors could publish folios, and pages of private folios were readable through the REST API. Fonts are now served from your site; press Download Fonts on Enrove → Settings → Fonts. Covers show a logo only if you choose one.

= 0.5.0 =
Theme switches and theme removal now ask before hiding content, and publishing a folio no longer clears its collection tags.

= 0.4.0 =
Security fix for headings in the eBook, Magazine and Newsletter themes, and published folios now return HTTP 200. Sample photos must be downloaded once from Settings → Imagery.

== Credits and licences ==

Enrove Folios is licensed under the GPLv2 or later. It includes or uses:

* **eicons** icon font (5.21.0) by Elementor, distributed under the GPLv3 as part of the Elementor plugin. Some glyphs are based on Font Awesome 4.7.0, licensed under the SIL Open Font License 1.1. https://github.com/elementor/elementor-icons
* **Tailwind CSS**, compiled into assets/build, licensed under the MIT licence. https://tailwindcss.com
* **Google Fonts** typefaces, fetched on request (not bundled) and served from your own site, each under the SIL Open Font License or Apache License 2.0.
* **The list of Google Fonts families** in `assets/data/google-fonts.json` (names, categories and styles, no font files) is taken from the font collection WordPress.org publishes for WordPress's own Font Library, https://s.w.org/images/fonts/wp-6.7/collections/google-fonts-with-preview.json.
* **Pexels photos**, fetched on request (not bundled), under the Pexels licence. Each photo is credited to its photographer on Enrove → Settings → Imagery.

= Source code and build =

The compiled admin stylesheet in `assets/build/` is generated from `assets/css/tailwind.css` with Vite and Tailwind CSS. The source, `package.json` and `vite.config.js` are included in the plugin. To rebuild it, run `npm install` and then `npm run build`.
