=== Duplicate Pages, Posts and CPT ===
Contributors: wpninjasde, jonastietgen, ferryabt
Tags: clone page, clone post, clone custom posts, clone custom post type, duplicate page, duplicate post, duplicate custom posts, duplicate custom post types
Requires at least: 4.0
Tested up to: 7.2
Stable tag: 1.5.1
Requires PHP: 7.0
License: GPL v3
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Duplicate pages, posts and custom post types with all their settings and contents with a single click.

== Description ==
This Plugin lets you duplicate posts, pages and every other custom post type. Lightning fast and with only one click. The copy starts as a draft with its own URL when published.
There are two ways to duplicate:

* Go to the dashboard and hover over the post you want to duplicate and click „duplicate"
* When editing a post or viewing it in the frontend click „duplicate" in the admin bar

Cloning works for posts created with Gutenberg or the classic editor as well as with page builders. The draft includes content, categories, tags, featured image references and custom fields. Edit locks and URL history stay with the original. Product SKUs, global unique IDs, sales totals and rating summaries stay with the original. Related records such as product variations are not copied. Use the WooCommerce duplicate action for variable products.
The plugin does not have any settings, it works right out of the box.
= For developers =

Use the duplicate_pages_posts_excluded_meta_keys filter to extend the list of excluded keys. It receives the list of keys and the original WP_Post.

= Do you like the plugin? =
[Leave a review](https://wordpress.org/support/plugin/duplicate-pages-posts/reviews/?rate=5#new-post), it makes all the difference for us!

== Changelog ==

= 1.5.1 =
* Fixed the Duplicate icon extending below the WordPress admin bar.

= 1.5 =
* Preserve backslashes in block attributes, excerpts and nested custom fields.
* Leave edit locks, previous editors and historical slugs and dates on the original.
* Check permissions for new drafts and taxonomy assignments and report copy failures.
* Improve the toolbar link and add the duplicate_pages_posts_excluded_meta_keys filter.

= 1.4 =
* Fixed a bug that could change the URL of the original page or post when you updated it while the duplicate was still a draft. New duplicates no longer inherit the original slug.

= 1.3 =
* Update to PHP 7.0
* Ensure support for recent WP versions

= 1.2 =
* Duplication now works as well for Beaver Builder and others (fix error in duplication of certain meta data)
* Removed erroneous addition of custom fields to metadata

= 1.1 =
* Fix error on non-existing custom meta fields
* Do not show Duplicate button in Admin Bar for non-duplicable pages.
