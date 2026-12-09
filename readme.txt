=== VideoWhisper Video for Tutor LMS ===
Contributors: videowhisper
Tags: tutor lms, video recorder, screen recorder, elearning, media capture
Requires at least: 6.9
Requires PHP: 8.2
Tested up to: 7.2
Stable tag: 0.1.7
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Capture webcam video, screen recordings, photos, audio, and screenshots directly into Tutor LMS Course Builder.

== Description ==

VideoWhisper Video for Tutor LMS adds a Media Capture tab to WordPress's existing Media modal in Tutor LMS Course Builder. Instructors can capture and review local webcam video, microphone audio, screen recordings, photos, and screenshots before saving them in the site's own Media Library.

The plugin keeps Tutor LMS's original media controls available. It adds course, lesson, and quiz-question media capture where the native controls already accept media. Quiz prompt captures are embedded in the question description and can be replaced or removed before the instructor confirms the existing Tutor LMS action.

== Features ==

* Record or capture webcam video, microphone audio, screen recordings, photos, and screenshots in a browser.
* Review a recording before it is uploaded to the local WordPress Media Library.
* Use captured media with Tutor LMS course thumbnails, intro videos, lesson media, descriptions, and quiz prompts.
* Respect the site's native WordPress upload limit.
* Keep the core capture workflow local: this plugin does not require a VideoWhisper account.

== Installation ==

1. Install and activate Tutor LMS.
2. Upload the `videowhisper-video-for-tutor-lms` folder to `/wp-content/plugins/`, or install the plugin ZIP from **Plugins → Add New → Upload Plugin**.
3. Activate **VideoWhisper Video for Tutor LMS**.
4. Open **Tutor LMS → VideoWhisper** to review capture settings.
5. Edit a course in Tutor LMS Course Builder and use the existing Media controls or the added Media Capture actions.

== Frequently Asked Questions ==

= Does this plugin require a VideoWhisper account? =

No. Captured media is uploaded to the site's own WordPress Media Library.

= Does this plugin send recordings to VideoWhisper? =

No. This plugin uploads captured media only to the WordPress Media Library on the site where it is installed. It does not send recordings to VideoWhisper services.

= Can I disable individual integration areas? =

Yes. Tutor LMS → VideoWhisper has separate toggles for Course Basics, lessons, and quiz questions.

= Where is the recorder source? =

The bundled recorder is built from the GPL-2.0-or-later VideoWhisper Webcam, Microphone & Screen Recorder source. Review its readable source and build instructions at https://github.com/videowhisper/Webcam-Microphone-Screen-Recorder/tree/8c058e45bd3f7412cbe20994f2db9668e4482433 . Build the WordPress variant with `npm ci` and `npm run build:wordpress`. Its manifest is in `assets/recorder/build-manifest.json`. WordPress supplies the React and JSX runtime. Source maps and development dependencies are not included in this plugin package.

= How can I request support quickly from VideoWhisper? =

Open **Connect** in the plugin settings to register or sign in with an email code. The optional connection can prefill the site and product in support inquiries and open previous conversations.

VideoWhisper CRM is an optional external service for registration and account-linked support. The Connect screen opens without contacting the CRM before connection. Clicking **Load registration form** sends the product identifier to [VideoWhisper CRM](https://consult.videowhisper.com/) to retrieve the configured form. Submitting the form with consent sends the site URL, product identifier, contact name and email, and the answers you enter. Email code confirmation sends the code to the CRM. Optional support diagnostics are shown for review. An administrator can disconnect in Connect to end future status checks. See the [privacy policy](https://www.videowhisper.com/view.php?p=Privacy+Policy) and [terms of use](https://www.videowhisper.com/view.php?p=Terms+of+Use).

VideoWhisper may offer eligible sites time-limited access to separate services or add-ons. The offer shows its availability, duration and what happens at expiry before you accept. The service offer creates no paid subscription and does not install any add-on. The features included in this directory product continue after the offer ends.

== Screenshots ==

1. VideoWhisper browser recorder preview, available from Media Capture in Tutor LMS Course Builder.

== Privacy ==

Captured media is uploaded to the WordPress Media Library on the site where this plugin is installed. The site owner controls WordPress media retention, access, backups, and any third-party storage or CDN configuration. Media capture requires no VideoWhisper service. See the FAQ for the optional Connect service and the data it uses.

== Third-party product notices ==

VideoWhisper Video for Tutor LMS is an independent integration. Tutor LMS is a third-party product available from Tutor LMS. WordPress is a product of the WordPress Foundation. All third-party product names and trademarks are the property of their respective owners. Their use here is solely to identify compatible products; no affiliation, endorsement, or sponsorship is implied.

== Changelog ==

= 0.1.7 =
* Move the optional VideoWhisper support connection details to the FAQ.

= 0.1.6 =
* Use the shared recorder build with WordPress React and JSX.
* Set the minimum requirements to WordPress 6.9 and PHP 8.2.

= 0.1.5 =
* Save microphone-only WebM recordings as audio in the WordPress Media Library. Video WebM recordings remain available to Tutor's video controls.

= 0.1.4 =
* Fix an upload error when saving an audio or video recording from Tutor Course Builder to the WordPress Media Library.

= 0.1.3.1 =
* Update the reviewed WordPress 7.2 compatibility metadata.

= 0.1.3 =
* Load the selected VideoWhisper CRM registration form on request in Connect.

= 0.1.2 =
* Load the shared built-in Connect client for email sign-in, registration and support.
* Use text links in the Connect reminder.

= 0.1.1 =
* Add optional support connection and eligible trial details in the Connect settings.

= 0.1.0 =

* Initial public release: browser media capture for Tutor LMS Course Builder and WordPress.org packaging/privacy documentation.

== Upgrade Notice ==

= 0.1.5 =
New microphone-only WebM recordings appear as audio in the Media Library.

= 0.1.4 =
Update to save audio and video recordings from Course Builder to your Media Library.

= 0.1.0 =

Initial release with local Tutor LMS media capture.
