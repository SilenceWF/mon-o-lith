# Translating the Hub

The Hub speaks **English** and **Greek**. Adding another language takes an afternoon and needs no programming.

## What there is to translate

Everything people read in the interface lives in `lang/<language>/*.php`: one folder per language, the same files in each. English
(`lang/en`) is the reference.

```
lang/en/ui.php        the shell: menus, buttons, search
lang/en/rooms.php     meeting rooms
lang/en/visitors.php  visitors … and so on (16 files)
```

Texts that belong to **your company** (department names, tile names, room names, the Hub's name) are not here: they are in your
company pack, where each can be written per language. See [PACK_GUIDE.md](PACK_GUIDE.md). A text missing in a language falls back
to your pack's default language.

## Steps

1. Copy the folder: `cp -r lang/en lang/xx` (use the two-letter code of the language, e.g. `de`, `fr`, `es`).
2. Translate the **values** (the part on the right of `=>`). Never change the keys on the left.
3. Keep what looks like code:
   * **Placeholders** such as `:name`, `:count`, `:date`. They are replaced by real values. They can move within the sentence
     but must stay: `'saved' => ':name is expected.'` → `':name wird erwartet.'`
   * **Plural forms** `{1} :count day|[2,*] :count days`: keep the `{1}` and `[2,*]` parts and translate the words. A language
     with more forms can use more ranges, e.g. `{0} …|{1} …|[2,4] …|[5,*] …`.
   * Apostrophes inside a text need a backslash in single quotes: `'Visitor\'s ticket'` (or use double quotes).
4. Run the checks. They report every missing key, every lost placeholder and every plural form that was flattened:

   ```bash
   php artisan test --filter=LanguageFilesTest
   ```

5. Offer the language to people: it appears in the language switch as soon as `lang/xx` exists. To make it the language a company
   starts with, list it in the pack's `locales:` (and `default_locale:`).
6. Look at it in the browser: the long German words and right-to-left languages show layout problems that no test finds. Please
   open an issue for any.

## Two small things that are not in `lang/`

* The **quick actions** in the ⌘K box (`todo call Maria tomorrow`, `book room 2 tomorrow 10-11`) understand English and Greek
  words (`app/Services/QuickActions/QuickActions.php` and `When.php`). Other languages can still use the box to search, and
  the English phrases work everywhere. Adding the words of your language is a welcome contribution; ask first in an issue.
* The names of the built-in **backgrounds** and **roles** exist in English and Greek (`app/Support/Backgrounds.php`,
  `app/Services/Roles.php`); in other languages the default language's names are shown.

## Contributing it back

Open a pull request with the new `lang/xx` folder (see [CONTRIBUTING.md](../CONTRIBUTING.md)). Mention who reviewed it: a native
speaker who uses the Hub is worth more than a perfect machine translation.
