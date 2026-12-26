=== VideoWhisper Video for Tutor LMS ===
Contributors: videowhisper
Tags: tutor lms, video recorder, screen recorder, elearning, media capture
Requires at least: 6.9
Requires PHP: 8.2
Tested up to: 7.2
Stable tag: 0.1.12
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Capture video, audio, screens and photos in Tutor LMS Course Builder. Review each capture and save it to your WordPress Media Library.

== Description ==

VideoWhisper Video for Tutor LMS adds a Media Capture tab to WordPress's existing Media modal in Tutor LMS Course Builder. Instructors can capture and review local webcam video, microphone audio, screen recordings, photos, and screenshots before saving them in the site's own Media Library.

[Record your first lesson with the quick-start guide](https://github.com/videowhisper/Webcam-Microphone-Screen-Recorder/blob/main/docs/tutor-lms-quick-start.md). Follow one clip from Course Builder to the learner’s lesson.

The plugin keeps Tutor LMS's original media controls available. It adds course, lesson, and quiz-question media capture where the native controls already accept media. Quiz prompt captures are embedded in the question description and can be replaced or removed before the instructor confirms the existing Tutor LMS action.

== Features ==

* Record or capture webcam video, microphone audio, screen recordings, photos, and screenshots in a browser.
* Review a recording before it is uploaded to the local WordPress Media Library.
* Use captured media with Tutor LMS course thumbnails, intro videos, lesson media, descriptions, and quiz prompts.
* Respect the site's native WordPress upload limit.
* Keep the core capture workflow local: this plugin does not require a VideoWhisper account.

== Installation ==

1. In your WordPress dashboard, open **Plugins → Add New Plugin**. Search for [Tutor LMS](https://wordpress.org/plugins/tutor/), select **Install Now**, then **Activate**.
2. On the same screen, search for **VideoWhisper Video for Tutor LMS**, select **Install Now**, then **Activate**.
3. Edit a course in **Tutor LMS → Courses**. In the **Curriculum** tab, open a lesson and select **Capture Video** in the video area. Choose **Webcam Video**, select **Continue**, and grant camera or microphone access when your browser asks.
4. Record a short clip, stop and play the preview. Select **Accept and send** to save the clip to the Media Library and attach it to the lesson. Select **Update**, then save the course.
5. When the course is published, open the lesson as an enrolled learner in a separate browser profile and play the saved clip.

Use a current browser over HTTPS. The WordPress upload limit applies. Open **Tutor LMS → VideoWhisper** to review capture settings, or follow the [step-by-step quick-start guide](https://github.com/videowhisper/Webcam-Microphone-Screen-Recorder/blob/main/docs/tutor-lms-quick-start.md).

== Frequently Asked Questions ==

= How do I use the optional Connect tab? =

This plugin works without a VideoWhisper account. Choose Email or use an existing verified Updater connection with your approval. After connecting, open Support to review an inquiry, Account to check the linked site and disconnect, Bonus to review a separate offer if available, or Downloads for Updater instructions. Connecting does not start a subscription. Optional site inventory is shared only when selected.

An email connection stores a masked contact label until disconnection. To request a code again, the original administrator can use Resend code once per minute for 15 minutes. The temporary retry record includes the address, registration name when needed and request type. The pending email remains until confirmation or restart. The connected Updater can supply its existing local contact and site account labels.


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

1. Open a lesson in Tutor LMS Course Builder and select Capture Video.
2. Play the webcam recording in the review screen before accepting the upload.
3. Check the attached video in the lesson editor and select Update to keep it.
4. Play the same recording as an enrolled learner in Tutor LMS.

Screenshots use a fictional course and AI-generated course artwork as sample media.

== Privacy ==

Captured media is uploaded to the WordPress Media Library on the site where this plugin is installed. The site owner controls WordPress media retention, access, backups, and any third-party storage or CDN configuration. Media capture requires no VideoWhisper service. See the FAQ for the optional Connect service and the data it uses.

== Third-party product notices ==

VideoWhisper Video for Tutor LMS is an independent integration. Tutor LMS is a third-party product available from Tutor LMS. WordPress is a product of the WordPress Foundation. All third-party product names and trademarks are the property of their respective owners. Their use here is solely to identify compatible products; no affiliation, endorsement, or sponsorship is implied.

== Changelog ==

= 0.1.12 =
* Choose the eligible streaming account before accepting an optional trial bonus when the provider offers several accounts for this site.

= 0.1.11 =
* Start with a new contact or a connected Updater. Request an email code or enter an existing code in separate tabs.

= 0.1.10 =
* Choose Email or an already connected Updater. Find support, account details, optional bonuses and downloads in separate tabs. Disconnect this plugin independently.
* Add a code resend option and remove the delayed connection reminder.

= 0.1.9 =
* Give Capture Video its own space in the course builder so the upload options and file requirements stay readable. Add a camera icon to the button.

= 0.1.8 =
* Add a dashboard install walkthrough, a quick-start guide and a four-step lesson capture gallery.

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
