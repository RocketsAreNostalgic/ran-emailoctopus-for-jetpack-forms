=== RAN EmailOctopus for Jetpack Forms ===
Contributors: rocketsarenostalgic
Tags: emailoctopus, jetpack forms, newsletter, contact form, signup form
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
X-Release-Please-Start-Version: x-release-please-start-version
Stable tag: 2.3.4
X-Release-Please-End: x-release-please-end
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html

Add a mailing list signup to your Jetpack forms. People tick a box to join your EmailOctopus list.

== Description ==

Someone who fills in your contact form is already interested in what you do. That's a good moment to ask if they'd like your newsletter, but Jetpack doesn't connect to EmailOctopus by itself.

RAN EmailOctopus for Jetpack Forms adds that step. Put a box to tick on your Jetpack form, and anyone who ticks it is added to your EmailOctopus list when they press Send. Everyone else's message reaches you as usual, and their address stays out of your list. It suits a venue, charity, shop or small business that already uses both, and would rather have one form than two.

= An example =

Suppose you run a small theater. Your group bookings form asks for a name, an email address and which show people want to see. You add a box that says "Send me news about shows and tickets".

A teacher fills it in and ticks the box. You get their inquiry, and they join your newsletter list with their first and last names filled in. The next person leaves the box empty. You get their inquiry, and nothing goes to EmailOctopus.

= Different forms, different lists =

You choose which forms can add people to a list. Your school visits form can add people to a list for teachers, while your newsletter page adds them to your main list. Any form you don't choose carries on as before.

For each one, you can:

* add people to any of your EmailOctopus lists.
* match the form's fields to the ones in your list, and split a full name into first and last.
* choose the page people see after they press Send.
* write your own messages for people who have joined or need to confirm by email.

If several forms need the same settings, they can share them.

= What stays the same =

Jetpack still runs the form, sends your notifications and saves the responses. If EmailOctopus can't be reached, you still get the message, and your thank-you page can tell the visitor that the signup didn't work.

If Jetpack marks a message as spam, that person isn't added to your list.

= How it differs from EmailOctopus's own plugin =

EmailOctopus's plugin puts forms you've made in EmailOctopus on your site. Use that if a signup form is all you need.

This plugin is for when the form is a Jetpack one, because you're also asking for something else. You need both plugins, because this one uses the EmailOctopus account you've connected in theirs.

= What you need =

You need Jetpack with its forms turned on, an EmailOctopus account, and the official EmailOctopus plugin with your API key in it.

If EmailOctopus labels your API key "legacy", as it does for keys made before October 2024, create a new one there and save it in the EmailOctopus plugin. The new key works with both plugins. You don't need to make a form in EmailOctopus.

Your form also has to be listed in **Jetpack → Forms**. Jetpack now puts new forms there for you, but an older form that was built into a page may need making again.

== Installation ==

1. Install and activate Jetpack, and turn on its forms.
2. Install the official EmailOctopus plugin and add your API key.
3. In **Plugins → Add Plugin**, search for "RAN EmailOctopus for Jetpack Forms", then install and activate it.
4. In **Jetpack → Forms**, choose or make a form with an email field and a checkbox. Publish it, and add it to a page.
5. Make a page to thank people after they send the form. Add a Shortcode block with `[ran_emailoctopus_jetpack_forms_subscription_message]` in it, so that they can see if they've joined.
6. Open **Settings → RAN EmailOctopus for Jetpack Forms**, or **RAN Apps → EmailOctopus** if you use more than one of our plugins. Go to the plugin's own **Settings** tab and choose **Add a signup**. Tick your form, choose the list people join, and save.
7. Check which fields go to EmailOctopus and which box people tick to join, then save. The plugin fills in the matches it's sure of, but doesn't use them until you save.
8. Choose your thank-you page, then choose **Save and turn on**. Nobody is added to your list before this.
9. Choose **Back to signups** and press **Health** to check the settings, then fill in the form yourself with the box ticked.

== Frequently Asked Questions ==

= Do people have to tick a box? =

Yes, and it has to be their choice. If they leave it empty, nothing about them goes to EmailOctopus.

The plugin only accepts Jetpack's checkbox or consent field, and only if people are free to leave the box empty. It won't use a box that's required, or one that's already ticked when the form opens. For the consent field, set "Permission to email" to "Add a privacy checkbox". The other choice has no box, and counts everyone who sends the form.

The plugin can't judge the wording beside the box. What your form says, and following the law where you and your visitors are, is up to you.

= Should I ask people to confirm by email? =

We recommend it, because it checks that the address works and that its owner wants your emails. It matters most if you have readers in the UK or EU, and it stops someone signing up another person's address. In EmailOctopus, open your list's **Consent & customisation** tab, choose **Double opt-in email** and turn it on.

EmailOctopus then emails a link to each new person. They're on your list as "Pending" until they click it, and your thank-you page asks them to look for the email.

= What if someone is already on my list? =

They aren't added again, and their details in EmailOctopus don't change. Your thank-you page shows them the same message as someone new.

You can write a different message for them, but it can reveal who's on your mailing list, because a malicious actor only has to sign up with someone else's address to find out. This is called enumeration.

Someone who unsubscribed is added back if they tick the box again. If your list uses double opt-in, they have to confirm first.

= Does my site keep a record of who agreed to join? =

Yes, as long as **Save responses** is on for your Jetpack form, which it is unless you turn it off. With it off, Jetpack deletes each response after about a day.

The saved response shows when someone sent the form and what they ticked. The plugin saves the ID of the list they asked to join, and whether the signup worked, with that response in your site's database. Those two don't appear on Jetpack's screens.

If you delete the response, you delete the whole record, so keep it if you may need to show that someone agreed.

= Why isn't my form in the settings? =

It has to be listed in **Jetpack → Forms**, and published. If you built it into a page with an older version of Jetpack, make it again there and swap it in.

= Why aren't people being added? =

Press **Health** next to the signup. It checks your form, your thank-you page, your field choices and your connection to EmailOctopus, and doesn't add anyone to your list. A common cause is a missing thank-you page.

If you've changed the form and your site uses a page cache, clear the cache. Visitors may still be using the old version of the form.

= Does it add everyone who has already filled in my form? =

No. It only works on messages sent after you've set it up.

= Does it work with RAN Turnstile for Jetpack Forms? =

Yes. Turnstile checks the visitor first, so a bot that it stops never reaches your list.

= Does it work on multisite? =

Yes. Each site has its own settings and its own EmailOctopus key. To activate the plugin for the whole network, activate Jetpack for the network first.

= What happens if I delete the plugin? =

Your forms go back to being ordinary Jetpack forms. The plugin removes its settings, and its notes about who signed up from your saved responses, on every site if you use a network. Your responses, your EmailOctopus key and the people on your list all stay.

== External services ==

This plugin sends the details of people who join your newsletter to EmailOctopus.

* **When someone ticks the box and sends the form,** your site asks EmailOctopus for your list's settings, then sends their email address, any other fields you've matched, and your API key. If EmailOctopus already has their address, your site also checks whether they'd unsubscribed, and adds them back if so. If they don't tick it, nothing is sent.
* **When you add a signup, open its settings or run a health check,** your site sends EmailOctopus your API key and asks for the names and fields of your lists. It doesn't send anything about your visitors.

You may need to mention this in your privacy policy. **Settings → Privacy → Policy Guide** in WordPress has wording you can use. See EmailOctopus's [terms](https://emailoctopus.com/legal/terms) and [privacy policy](https://emailoctopus.com/legal/privacy).

Jetpack handles the form itself under its own terms. See the [Jetpack Privacy Center](https://jetpack.com/support/privacy/) and [Automattic's Terms of Service](https://wordpress.com/tos/).

This plugin is made by [Rockets Are Nostalgic](https://rocketsarenostalgic.com/). It isn't affiliated with EmailOctopus, Automattic or Jetpack. We also make [other WordPress plugins](https://wordpress.org/plugins/author/rocketsarenostalgic/).

== Source code ==

`assets/ran-collapsible-card.js` is minified. It's built from `src/ran-collapsible-card.js` and WordPress's own `@wordpress/ui` package. The source and the build command are [on GitHub](https://github.com/RocketsAreNostalgic/ran-emailoctopus-jetpack-forms).

== Screenshots ==

1. A newsletter signup form, with a box to tick.
2. Two signups, each adding people to its own EmailOctopus list.
3. The settings for one of them, matching the form's fields to the list's.

== Changelog ==

= 2.4.0 =
* The plugin now uses version 2 of EmailOctopus's API. If EmailOctopus labels your API key "legacy", create a new one there and save it in the EmailOctopus plugin. Until you do, nobody new is added to your list.
* You can choose any list in your account, without making an EmailOctopus form for it first.
* A box only counts as a yes if people are free to leave it empty. If your form's box can't be used, the settings say what to change.
* A link to your page can't tick the box for someone. It always starts empty.
* If a value doesn't fit its EmailOctopus field, such as a word in a number field, it's left out and the person is still added.
* If someone ticks several choices in a field you've matched, all of them are sent, not only the first.
* A ticked signup box now works on sites that aren't in English. Before, people who ticked it there may not have been added.
* People are now added when they use an old, cached copy of your page. Before, they weren't after about a day, and nothing told you.
* Fields are no longer missed because their label has a comma or other punctuation in it.
* Setting up a signup is now three short steps on one page. The plugin matches the fields it's sure of for you to check, and nobody is added to your list until you save the last step.
* When you add a signup, a form that's already set up links to its settings.
* If you change a form or list so that your choices no longer fit, the settings say what to fix. Your saved choices stay until you change them.
* What the settings called an "integration profile" is now a "signup".
* The list of signups shows the names of your forms and lists, and an EmailOctopus list without a name appears as "Untitled".
* Deleting the plugin now removes its settings, and its notes about who signed up, on every site if you use a network.
* Someone who unsubscribed can now join again by ticking the box. Before, they were told they'd subscribed but weren't put back on the list.
* Each saved form response now notes which list the person asked to join, even if you change the signup's list later.
* People already on your list see the same message as someone new, so the message doesn't give away who's on it.
* There's suggested wording for your privacy policy under Settings → Privacy → Policy Guide, and the ready-made form has a privacy note under its box.
* The plugin has a new logo, and its settings page has a new header and colors.
* In high contrast mode, the settings page now shows which tab you're on.
* If you use more than one of our plugins, their pages are now together under RAN Apps in the sidebar.
* Tested with WordPress 7.2.

See the [full history on GitHub](https://github.com/RocketsAreNostalgic/ran-emailoctopus-jetpack-forms/blob/main/CHANGELOG.md).

== Upgrade Notice ==

= 2.4.0 =
Before you update, replace your EmailOctopus API key if EmailOctopus labels it "legacy".
