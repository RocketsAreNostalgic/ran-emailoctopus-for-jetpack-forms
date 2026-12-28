![RAN EmailOctopus for Jetpack Forms. Add a mailing list signup to your Jetpack forms.](https://raw.githubusercontent.com/RocketsAreNostalgic/ran-emailoctopus-for-jetpack-forms/main/wordpress-org/assets/banner-1544x500.png)

# RAN EmailOctopus for Jetpack Forms

**Overview** · Rockets Are Nostalgic

---

RAN EmailOctopus for Jetpack Forms lets people join your EmailOctopus list from the Jetpack forms you already have. Put a box to tick on your form, and anyone who ticks it is added to your list when they press Send.

For example, suppose a small theater has a form for group bookings, with a box that says "Send me news about shows and tickets". A teacher fills it in and ticks the box. The theater gets the inquiry, and the teacher joins its newsletter list. The next person leaves the box empty. The theater gets that inquiry too, and nothing goes to EmailOctopus.

Jetpack still runs the form, sends your notifications and saves the responses. If EmailOctopus can't be reached, you still get the message, but the signup isn't tried again. Add that person in EmailOctopus yourself.

## What you need

- WordPress 6.8 or newer.
- PHP 8.0 or newer.
- Jetpack 15.7.1 or newer, with its forms turned on.
- An EmailOctopus account with at least one list. You don't need to make a form in EmailOctopus.
- The official EmailOctopus plugin, installed and active, with your API key in it. This plugin uses the same key, and WordPress won't activate it without that plugin. If EmailOctopus labels your key "legacy", as it does for keys made before October 2024, create a new one. The new key works with both plugins.

## Install

1. Install and activate Jetpack, and turn on its forms.
2. Install and activate the official EmailOctopus plugin, and add your API key.
3. Download `ran-emailoctopus-for-jetpack-forms-<version>.zip` from [Releases](https://github.com/RocketsAreNostalgic/ran-emailoctopus-for-jetpack-forms/releases). Don't use GitHub's **Source code** archives.
4. In WordPress, open **Plugins → Add Plugin → Upload Plugin**, upload the ZIP, and activate **RAN EmailOctopus for Jetpack Forms**.

The plugin doesn't update itself. To update, upload the ZIP from a newer release the same way, and let WordPress replace the installed version. Your settings are kept. From 2.3.4 or older, follow the steps below instead.

## Moving from 2.3.4 or older

The plugin's folder, shortcode and filters have new names, so a newer version installs beside the old one instead of replacing it. These steps move your settings across, and need [WP-CLI](https://wp-cli.org/). Back up your database first.

1. Make sure the official EmailOctopus plugin is active, and that your API key in it isn't labeled "legacy" in EmailOctopus.
2. In the old plugin, open each signup, which it calls an integration profile. If its EmailOctopus destination starts with "Form:", choose the list instead, then **Save and refresh field choices**. The new version only adds people to lists. If one signup still uses a form, none of them will work.
3. Deactivate the old plugin, but don't delete it from the **Plugins** screen. If your copy was built from this repository after 2.3.4, that deletes its settings, and the signup results saved with your form responses. Nobody is added to your list until step 6.
4. Copy the settings:

    ```sh
    wp option get ran_emailoctopus_jetpack_forms_settings --format=json | wp option update ran_emailoctopus_for_jetpack_forms_settings --format=json --autoload=no
    ```

5. Change the shortcode on your success pages:

    ```sh
    wp search-replace ran_emailoctopus_jetpack_forms_subscription_message ran_emailoctopus_for_jetpack_forms_subscription_message
    ```

    If your theme or custom code uses the shortcode, or the plugin's filters or CSS classes, change `emailoctopus_jetpack_forms` to `emailoctopus_for_jetpack_forms` there, and `emailoctopus-jetpack-forms` to `emailoctopus-for-jetpack-forms`.

6. Install and activate the new version, and open its **Settings** tab. If your signups aren't there, don't add new ones, because that replaces the settings you copied. Deactivate the new version and activate the old one. Repeat steps 2 to 4, then activate the new version again.
7. Clear any page cache, then fill in your form with the box ticked.
8. Open each signup. Under **After they sign up**, empty **Existing subscriber message**, then save. Version 2.3.4 saved a message there that says when an address is already registered, so a stranger can find out who's on your list by entering their address. With the box empty, people already on your list see the same message as someone new.
9. When everything works, delete the old plugin's files, then its settings:

    ```sh
    wp plugin delete ran-emailoctopus-jetpack-forms
    wp option delete ran_emailoctopus_jetpack_forms_settings
    ```

Don't have both versions active. Each would try to add the same person, and your success page would show the wrong message, or none. On a multisite network, work through steps 2, 4, 5 and 8 on each site, and delete the old settings on each. Add `--url=` and the site's address to the commands.

## Set up a form

1. In **Jetpack → Forms**, choose or make a form with an email field and a checkbox. Publish it, and add it to a page.
2. Make a page to thank people after they send the form. Add a Shortcode block with `[ran_emailoctopus_for_jetpack_forms_subscription_message]` in it, so that they can see if they've joined.
3. Open **Settings → RAN EmailOctopus for Jetpack Forms**, or **RAN Apps → EmailOctopus** if you have that menu. Go to the **Settings** tab and choose **Add a signup**. The three steps are on one page, and each has its own save button:
    1. **Form and list:** tick your form, and choose the list people join. The signup gets the form's name unless you enter another.
    2. **Match the fields:** check which fields go to EmailOctopus, and which box people tick to join. The plugin fills in the matches it's sure of, but doesn't use them until you save.
    3. **After they sign up:** choose your thank-you page. The messages are already written, and you can change them. Then choose **Save and turn on**.
4. Choose **Back to signups** and press **Health** to check the settings. This doesn't add anyone to your list.
5. Fill in the form yourself, with the box ticked.

Nobody is added to your list until the last step is saved. You can stop after any step and come back: the signup says **Setup not finished** in the list until then.

If you later change the form or the list so that a match no longer works, that step says what to fix. Your saved choices stay until you change them.

To start from a ready-made form, add the **Contact Newsletter Form** pattern to a page. It's in the **RAN EmailOctopus Forms** category, and has a short privacy note under the box. Jetpack saves it as a form for you.

## Use

### Signups

A signup holds the settings for one or more forms: which list people join, which fields are used, the page people land on (its success page) and the messages. Forms that need different settings need separate signups. A form you don't add to a signup works as it did before.

### The success page

Every signup uses the same shortcode, and two signups can use the same page. The plugin works out which message to show from the form that was sent. The message appears once, for up to 10 minutes after the form is sent, and only on the success page for that form. At any other time the shortcode shows nothing.

### With RAN Turnstile for Jetpack Forms

Both plugins can work on the same form. Turnstile checks the visitor first, so a bot that it stops never reaches your list. You can keep Akismet on too. If Jetpack marks a message as spam, that person isn't added.

### Change the settings in code

Developers can change what a signup uses. Each filter receives the saved value, then the signup's ID:

| Filter                                                         | Value                                                                                                             |
| -------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------- |
| `ran_emailoctopus_for_jetpack_forms_emailoctopus_list_id`      | ID of the EmailOctopus list.                                                                                      |
| `ran_emailoctopus_for_jetpack_forms_emailoctopus_email_source` | Key of the form's email field.                                                                                    |
| `ran_emailoctopus_for_jetpack_forms_newsletter_source`         | Key of the checkbox or consent field.                                                                             |
| `ran_emailoctopus_for_jetpack_forms_emailoctopus_field_map`    | Array of matched fields, keyed by EmailOctopus tag. Each has a `source` (the form field's key) and a `transform`. |
| `ran_emailoctopus_for_jetpack_forms_contact_success_url`       | Address of the success page.                                                                                      |

A field's key is its label in lowercase, with anything other than a to z and 0 to 9 replaced by underscores. "First name" becomes `first_name`. If the label has letters from another alphabet, as with "Новости" or "Ваш e-mail", or has no letters or digits, the key is `label_` and a short hash of it. If you change the success page's address, the shortcode still only works on the page chosen in the settings.

## Limits worth knowing first

- **Only forms listed in Jetpack → Forms:** an older form that was built into a page may need making again there.
- **One signup for each form:** don't connect the same form to EmailOctopus through another plugin either, because both would try to add the same person.
- **Only a box that people are free to leave empty counts as a yes:** use a Jetpack checkbox that isn't required and isn't already ticked, or Jetpack's consent field with its **Permission to email** set to **Add a privacy checkbox**. The field's other setting counts everyone who sends the form, so the plugin won't use it. You can't use a dropdown or a set of choices. The box always starts empty, even if a link to the page asks Jetpack to tick it.
- **The wording beside the box is up to you:** the plugin can't judge it. What your form says, and following the law where you and your visitors are, is your responsibility.
- **We recommend double opt-in:** it checks that the address works and that its owner wants your emails. It matters most if you have readers in the UK or EU, and it stops someone signing up another person's address. In EmailOctopus, open your list's **Consent & customisation** tab, choose **Double opt-in email** and turn it on. EmailOctopus then emails a link to each new person, who is on your list as "Pending" until they click it. Your success page asks them to look for the email.
- **Field labels:** each field you use needs its own label, in any alphabet. Forms that share a signup need the same labels, on the same kinds of field.
- **Fields with a set format:** a value that doesn't fit the field in EmailOctopus is left out, and the person is still added. A number field needs a whole number, and a choice has to match one of the choices in your list exactly. A date field needs a date like 2026-12-31, so set the date field on your Jetpack form to that format.
- **People already on your list:** they aren't added again, and their details in EmailOctopus don't change. By default they see the same message as someone new. A different message can reveal who's on your mailing list, because a malicious actor only has to sign up with someone else's address to find out. This is called enumeration. Someone who unsubscribed is added back if they sign up again. With single opt-in, that means anyone who types in their address can add them back. With double opt-in, EmailOctopus asks the owner of the address first, so it's the safer choice.
- **Your record of each signup:** Jetpack's saved response shows when someone sent the form and what they ticked. The plugin saves the ID of the list they asked to join, and whether the signup worked, with that response in your site's database. Those two don't appear on Jetpack's screens. If you delete the response, you delete the whole record, so keep it if you may need to show that someone agreed. Leave **Save responses** on for your form too, or Jetpack deletes each response after about a day.
- **Page caching:** people are added even if they use an old copy of your page, including one saved before you set up the signup. If you change the form itself, such as the words beside the box, clear your page cache so that visitors see the new version.
- **On multisite:** each site has its own signups and its own EmailOctopus key. To activate the plugin for the whole network, activate Jetpack and the official EmailOctopus plugin for the network first.
- **Deleting the plugin:** this removes the signups you set up, the EmailOctopus names it saved, and its notes about who signed up from your saved responses, on every site if you use a network. The responses, your EmailOctopus key and the people on your list stay.

## What's sent to EmailOctopus

- **When someone ticks the box and sends the form,** your site asks EmailOctopus for your list's settings, then sends their email address, any other fields you've matched, and your API key. If EmailOctopus already has their address, your site also checks whether they'd unsubscribed, and adds them back if so. If they don't tick it, nothing is sent.
- **When you add a signup, open its settings or run a health check,** your site sends your API key and asks for the names and fields of your lists. It doesn't send anything about your visitors.

You're responsible for your own EmailOctopus and Jetpack accounts, and for telling your visitors about these services. **Settings → Privacy → Policy Guide** has suggested wording for your privacy policy. See EmailOctopus's [terms](https://emailoctopus.com/legal/terms) and [privacy policy](https://emailoctopus.com/legal/privacy), and the [Jetpack Privacy Center](https://jetpack.com/support/privacy/).

## Where next

- [Quality checks](https://github.com/RocketsAreNostalgic/ran-emailoctopus-for-jetpack-forms/blob/main/QUALITY.md): how to run the checks on your own computer.
- [Releases](https://github.com/RocketsAreNostalgic/ran-emailoctopus-for-jetpack-forms/blob/main/RELEASE.md): how a version is built and published.
- [Support](https://github.com/RocketsAreNostalgic/.github/blob/main/SUPPORT.md): what to include in a question or bug report, and what to leave out.
- [Contributing](https://github.com/RocketsAreNostalgic/.github/blob/main/CONTRIBUTING.md): how to report issues and suggest changes.
- [Security](https://github.com/RocketsAreNostalgic/.github/blob/main/SECURITY.md): how to report a security problem privately.

## License

Licensed under [GPL-2.0-or-later](LICENSE), including the images. Rockets Are Nostalgic™ and our logos are our trademarks, and the license doesn't give permission to use them as your own brand. This project is independent, and isn't affiliated with or endorsed by WordPress, EmailOctopus or Automattic.
