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
License URI: https://www.gnu.org/licenses/gpl-2.0.html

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

Jetpack still runs the form, sends your notifications and saves the responses. If EmailOctopus can't be reached, you still get the message, and your thank-you page can tell the visitor that the signup didn't work. The plugin doesn't try again, so add that person in EmailOctopus yourself.

If Jetpack marks a message as spam, that person isn't added to your list.

= How it differs from EmailOctopus's own plugin =

EmailOctopus's plugin puts forms you've made in EmailOctopus on your site. Use that if a signup form is all you need.

This plugin is for when the form is a Jetpack one, because you're also asking for something else. You need both plugins, because this one uses the EmailOctopus account you've connected in theirs.

= What you need =

You need Jetpack 15.7.1 or newer with its forms turned on, an EmailOctopus account, and the official EmailOctopus plugin with your API key in it.

If EmailOctopus labels your API key "legacy", as it does for keys made before October 2024, create a new one there and save it in the EmailOctopus plugin. The new key works with both plugins. You don't need to make a form in EmailOctopus.

Your form also has to be listed in **Jetpack → Forms**. Jetpack now puts new forms there for you, but an older form that was built into a page may need making again.

== Installation ==

1. Install and activate Jetpack, and turn on its forms.
2. Install and activate the official EmailOctopus plugin, and add your API key.
3. In **Plugins → Add Plugin**, search for "RAN EmailOctopus for Jetpack Forms", then install and activate it.
4. In **Jetpack → Forms**, choose or make a form with an email field and a checkbox. Publish it, and add it to a page.
5. Make a page to thank people after they send the form. Add a Shortcode block with `[ran_emailoctopus_for_jetpack_forms_subscription_message]` in it, so that they can see if they've joined.
6. Open **Settings → RAN EmailOctopus for Jetpack Forms**, or **RAN Apps → EmailOctopus** if you have that menu. On its **Settings** tab, choose **Add a signup**. Tick your form, choose the list people join, and save.
7. Check which fields go to EmailOctopus and which box people tick to join, then save.
8. Choose your thank-you page, then choose **Save and turn on**. Nobody is added to your list before this.
9. Fill in the form yourself, with the box ticked.

== Frequently Asked Questions ==

= Do people have to tick a box? =

Yes, and it has to be their choice.

The plugin only accepts Jetpack's checkbox or consent field, and only if people are free to leave the box empty. It won't use a box that's required, or one that's already ticked when the form opens. For the consent field, set "Permission to email" to "Add a privacy checkbox".

The plugin can't judge the wording beside the box. What your form says, and following the law where you and your visitors are, is up to you.

= Should I ask people to confirm by email? =

We recommend it, because it checks that the address works and that its owner wants your emails. It matters most if you have readers in the UK or EU. In EmailOctopus, open your list's **Consent & customisation** tab, choose **Double opt-in email** and turn it on.

EmailOctopus then emails a link to each new person. They're on your list as "Pending" until they click it, and your thank-you page asks them to look for the email.

= What if someone is already on my list? =

They aren't added again, and their details in EmailOctopus don't change. Your thank-you page shows them the same message as someone new.

You can write a different message for them, but then anyone can find out if a person is on your list by signing up with that person's address.

Someone who unsubscribed is added back if they sign up again. With single opt-in, anyone who types in their address can do that. With double opt-in, EmailOctopus asks the owner first, so it's the safer choice.

= Does my site keep a record of who agreed to join? =

Yes, as long as **Save responses** is on for your Jetpack form, which it is unless you turn it off. With it off, Jetpack deletes each response after about a day.

The saved response shows when someone sent the form and what they ticked. The plugin adds the ID of the list they asked to join, and whether the signup worked.

Keep it if you may need to show that someone agreed.

= Why aren't people being added? =

Press **Health** next to the signup. It checks your form, thank-you page, fields and connection to EmailOctopus, and shows recent failures. It never adds anyone.

If you've changed the form and your site uses a page cache, clear it.

= Does it work on multisite? =

Yes. Each site has its own settings and its own EmailOctopus key.

= What happens if I delete the plugin? =

The plugin removes its settings, and its notes about who signed up from your saved responses, on every site if you use a network. Your responses, your EmailOctopus key and the people on your list all stay.

== External services ==

This plugin sends the details of people who join your newsletter to EmailOctopus.

* **When someone ticks the box and sends the form,** your site asks EmailOctopus for your list's settings, then sends their email address, any other fields you've matched, and your API key. If EmailOctopus already has their address, your site also checks whether they'd unsubscribed, and adds them back if so. If they don't tick it, nothing is sent.
* **When you add a signup, open its settings or run a health check,** your site sends EmailOctopus your API key and asks for the names and fields of your lists. It doesn't send anything about your visitors.

You may need to mention this in your privacy policy. **Settings → Privacy → Policy Guide** in WordPress has wording you can use. See EmailOctopus's [terms](https://emailoctopus.com/legal/terms) and [privacy policy](https://emailoctopus.com/legal/privacy).

Jetpack handles the form itself under its own terms. See the [Jetpack Privacy Center](https://jetpack.com/support/privacy/) and [Automattic's Terms of Service](https://wordpress.com/tos/).

This plugin is made by [Rockets Are Nostalgic](https://rocketsarenostalgic.com/). It isn't affiliated with EmailOctopus, Automattic or Jetpack. We also make [other WordPress plugins](https://wordpress.org/plugins/author/rocketsarenostalgic/).

== Source code ==

`assets/ran-collapsible-card.js` is minified. Its source and build command are [on GitHub](https://github.com/RocketsAreNostalgic/ran-emailoctopus-for-jetpack-forms).

== Screenshots ==

1. A newsletter signup form, with a box to tick.
2. Two signups, each adding people to its own EmailOctopus list.
3. The settings for one of them, matching the form's fields to the list's.

== Changelog ==

= 2.4.0 =
* The plugin needs a new API key if EmailOctopus labels yours "legacy". Until you replace it, nobody new is added to your list.
* Setup is now three short steps on one page.
* A box only counts as a yes if people are free to leave it empty.
* People are no longer missed on sites that aren't in English, or when your page is cached.
* Field labels can be in any alphabet.
* Someone who unsubscribed can join again by ticking the box.
* You now need Jetpack 15.7.1 or newer, and the official EmailOctopus plugin.
* File and image choice fields aren't sent any more.
* **Health** shows recent failed signups, and why.
* The plugin's folder, shortcode and filters have new names. See [Moving from 2.3.4 or older](https://github.com/RocketsAreNostalgic/ran-emailoctopus-for-jetpack-forms#moving-from-234-or-older).

See the [full history on GitHub](https://github.com/RocketsAreNostalgic/ran-emailoctopus-for-jetpack-forms/blob/main/CHANGELOG.md).

== Upgrade Notice ==

= 2.4.0 =
Before you update, replace your EmailOctopus API key if EmailOctopus labels it "legacy".
