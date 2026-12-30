=== Lightheart AI Bot Control ===
Contributors: dave.ligthart, daveligthart-1
Tags: ai bots, crawlers, bot control, rate limiting, woocommerce
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.2.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

See which bots visit your site, preview a request limit and try it for 15 minutes before saving a permanent rule.

== Description ==

Lightheart AI Bot Control starts in **monitoring mode**. Open **AI Bot Control** to see the last 24 hours of crawler activity. Select a busy hour to see which crawlers made the most requests.

Limit requests across the site or choose searches, WooCommerce shop filters or other public pages. For example, you can slow GPTBot on searches while leaving article pages open. A rule for a specific page type takes priority over a sitewide rule.

== Installation ==

1. Install and activate the plugin. On multisite, activate it separately on each site.
2. Open **AI Bot Control** and wait for crawler traffic to appear.
3. Under **Preview a rule**, choose a crawler and page type. Select **Rate limit**, set the requests per minute and click **Preview impact**.
4. Choose **Try for 15 minutes** to test on live traffic. During the trial, use **Keep trial rule** to make it permanent or **End trial** to stop early.

To skip the trial, choose **Save permanent rule** from the preview. Saving ends the current trial and replaces any rule for the same crawler and page type.

== Frequently Asked Questions ==

= How do I limit bots I don't recognize? =

Choose **Unidentified AI bots** or **Other unidentified bots**. Create a separate rule for each group. All matching bots and IP addresses share that group's allowance for the selected pages.

The plugin looks for unfamiliar names ending in bot, crawler or spider. Names containing AI, GPT or LLM suggest AI activity. Bots can disguise themselves, and useful services can match too. Start with a trial.

Rules for named crawlers take priority. Googlebot, bingbot, recognized link previews and user-initiated agents are for monitoring only. **Unclassified** requests always pass. Counting them is optional.

= What does the preview tell me? =

It estimates how many recent requests the rule would have allowed or refused, using complete minutes of recorded traffic. The preview leaves your rules unchanged. Only one live trial can run at a time.

= What happens when a bot reaches its limit? =

All matching requests share the same limit, even across different IP addresses. The allowance resets at the start of each minute.

* **Rate limit** returns HTTP 429 with a Retry-After header. Browsers see the wait time. Plain-text clients get a short message.
* **Block** returns HTTP 403.
* **Pause all rules** stops enforcement and keeps saved rules.

= Why is some traffic missing? =

Rules cover public GET and HEAD requests that reach WordPress. They skip signed-in users, previews, feeds, robots.txt, REST requests and WooCommerce cart, checkout and account activity.

A cache or CDN may answer before WordPress runs. Check that it respects the plugin's no-cache headers. Ask your host or CDN for help with large floods.

= Can this prevent AI training? =

A block can refuse future matching requests. It cannot remove earlier copies or catch every scraper. Blocking search crawlers can also reduce your visibility in AI search results. You can also review a suggested robots.txt rule without changing your file.

== Privacy ==

The plugin stores minute-by-minute counts by crawler and page type on your site. It saves no visitor IPs, raw user agents, search terms or full URLs. Hourly cleanup removes counts older than 24 hours. Delayed WP-Cron jobs can extend retention.

Deactivation pauses rules and stops cleanup. Uninstalling deletes the current site's plugin data.

== External services ==

**Googlebot range checking** is optional and off by default. When enabled, the plugin downloads [Google's crawler address list](https://developers.google.com/static/crawling/ipranges/common-crawlers.json) daily. Google receives your server's IP and standard WordPress headers, which may include the site URL.

Visitor addresses stay on your site. Enable this reporting feature only if your host supplies the correct client IP. It has no effect on access rules.

[Google terms](https://policies.google.com/terms) · [Privacy policy](https://policies.google.com/privacy)

== Changelog ==

= 1.2.2 =
* Added an optional review link that stays hidden until WordPress.org lists the plugin.

= 1.2.1 =
* The rate-limit page shows the wait time and robot logo. Plain-text responses remain available.

= 1.2.0 =
* Set separate limits for unidentified AI bots and other unidentified bots.
* Improved crawler matching and rule previews.

= 1.1.2 =
* Added icons to crawler activity, rules and previews.

= 1.1.1 =
* Preserved admin notices and existing settings. Fixed rate-limit counts on WordPress Playground.

= 1.1.0 =
* Added hourly traffic charts and shortcuts for previewing and editing rules.
