=== GEOAIPilot – AI Visibility Check and Fixes ===
Contributors: geoaipilot
Tags: geo, ai seo, llms.txt, ai crawlers, schema
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

GEO AI Pilot: check how well ChatGPT, Claude and other AI assistants can read your site, fix three things in one click, and see which AI tools visit.

== Description ==

More people now ask AI assistants such as ChatGPT, Claude and Perplexity instead of searching. Before an assistant can say anything accurate about your business, it has to be able to read your site.

GEOAIPilot (also written GEO AI Pilot), by Secular Labs, India, shows you how readable your site is and fixes the simple things for you.

This kind of work is called GEO, short for Generative Engine Optimization. Some people call it AI SEO, AI search optimization or answer engine optimization (AEO). It sits alongside your normal SEO and does not replace it.

**What you get**

* **A score out of 100** for your home page, with a score for each area (AI crawler access, discovery, meta tags, structured data, content, trust and freshness) and a checklist of what is left to fix, with the points each item is worth.
* **Three one-click fixes, each with an Undo:**
  * Let AI tools in: adds lines to WordPress's robots.txt that name the main AI tools and allow them.
  * Add an llms.txt: serves a list of your main pages at /llms.txt, rebuilt from your site each time it is read, so it is current the moment you publish or update a page.
  * Say who you are: adds your organisation's name, address and logo to the home page in the format machines read.
* **Which AI tools read which pages**: a count of visits from GPTBot, OAI-SearchBot, ChatGPT-User, ClaudeBot, Claude-SearchBot, Claude-User, PerplexityBot, Perplexity-User, CCBot and Bytespider, for the last 7 and 30 days.
* **A monthly re-check** (off until you switch it on) that keeps your score history and tells you when the score drops by 5 points or more, and which checks changed.
* **Optional emails**, each with its own switch: a monthly summary and a score-drop alert, sent by your own site.
* **A dashboard widget** with your score and the last 7 days of AI tool visits.
* **A per-page check** in the editor for posts, pages and WooCommerce products: does the page show a date, name an author or organisation, have a heading written as a question, and have its text in the HTML.

**Works with your SEO plugin**

If Yoast SEO, Rank Math, All in One SEO or SEOPress is active, GEOAIPilot does not add organisation details a second time, and it does not add a second llms.txt when your site already has one. The plugin page tells you when this is the case.

**What this plugin does not do**

It checks whether AI assistants *can read* your site. It does not rewrite your pages, does not get your business mentioned on other sites, and does not track whether assistants name your business. No one can promise that an assistant will mention you.

**Free and paid**

Everything in this plugin is free and works without an account or a payment. If you want the remaining work done for you, a one-time Fix Pack and monthly plans are available on the [GEOAIPilot plans page](https://geoaipilot.com/plans). The plugin mentions them on its own page only.

**Honest limits of the visit log**

Only the AI tool's name, the day and the page path are counted. No IP addresses and no personal data are stored. Page caching or a CDN can answer an AI tool without WordPress running, so real numbers can be higher than shown. A tool's name can be faked by someone else. Counts are deleted after 90 days.

== External services ==

This plugin connects to **[geoaipilot.com](https://geoaipilot.com/)**, a service run by Secular Labs, India, to calculate the score. The scoring is done on that server, not in the plugin.

* **What is sent:** your site's home address (for example https://example.com/) and the label "wordpress-plugin". Nothing else: no email address, no user data, no visit counts.
* **When:** only after you tick the agreement box and press "Check my site" on the plugin page, and, if you switch on the monthly re-check, once every 30 days after that. Nothing is sent on activation. The service accepts up to five checks a day per site.
* **What happens there:** geoaipilot.com reads your public home page and a few public files (such as robots.txt and llms.txt), as any visitor could, and returns the score. The score and the date, without the details, are kept and shown on a public page at geoaipilot.com/score/your-site. That page shows the latest score for the home page only, with its date, each new check updates it, and it explains how to have it removed.
* Terms: [geoaipilot.com/terms](https://geoaipilot.com/terms#wordpress)
* Privacy: [geoaipilot.com/privacy](https://geoaipilot.com/privacy#wordpress)

The emails are sent by your own WordPress site with its normal mail settings; they do not pass through geoaipilot.com. The per-page check loads the page from your own site only.

== Installation ==

1. Install and activate the plugin.
2. Go to Tools, GEOAIPilot.
3. Tick the agreement box and press "Check my site".

== Frequently Asked Questions ==

= Is it GEOAIPilot or GEO AI Pilot? =

Both are the same plugin. The name is written as one word, GEOAIPilot. People also search for it as GEO AI Pilot, GEO Pilot or geoaipilot.

= What is GEO? =

GEO means Generative Engine Optimization: making a website easy for AI assistants such as ChatGPT, Claude, Gemini and Perplexity to read and understand. It is also called AI SEO or answer engine optimization (AEO). This plugin covers the technical part: AI crawler access, an llms.txt file, structured data (schema) and a readability score.

= Will this make ChatGPT or Claude recommend my business? =

No plugin can promise that. The score measures whether AI assistants can read your site, which is the first requirement. Whether they mention you also depends on your content and on what other sites say about you.

= My site has its own robots.txt file. What happens? =

WordPress cannot change a robots.txt file that exists on your server, so the plugin explains this and changes nothing.

= Why does the visit log show fewer visits than I expected? =

If a caching plugin or a CDN answers the request, WordPress never runs and the visit cannot be counted.

= Why did my score change? =

The score is for your home page only, not your whole site, and it is a snapshot from the day of the check. It changes when your site changes: new pages, a redesign or new features can move it up or down. The public page at geoaipilot.com/score/your-site shows the latest score for the home page, with its date, and each new check updates it. Anyone can run the free check at [geoaipilot.com](https://geoaipilot.com/) to see the current score.

= Does it work on multisite? =

Yes. Each site has its own settings, score and visit log.

= What is removed when I delete the plugin? =

Its settings, score history, visit log table, per-page check results and scheduled jobs.

== Screenshots ==

1. Your AI-readiness score for the home page, with a score for each area.
2. What is left to fix, the points each item is worth, and who can fix it.
3. Three fixes you can apply in one click, each with an Undo.
4. Which AI tools read which pages in the last 7 and 30 days.
5. The dashboard widget: your score and the last 7 days of AI tool visits.

== Changelog ==

= 0.1.0 =
* First version.
