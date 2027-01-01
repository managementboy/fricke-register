# Fricke Stammbaum

An optional theme for [webtrees](https://github.com/fisharebest/webtrees) that lets you follow one family at a time. Tap a relative to put them in the middle of the tree. The count above each parent shows the longest visible line beyond them. Tap the count to open one generation. Tap again to fold that branch. Each side opens independently. Use **Back** to retrace a step or **Start** to return to the first person.

[Why I redesigned my family tree to show one family at a time](https://elkin.de/i-opened-my-family-tree-and-couldnt-find-myself/?utm_source=github&utm_medium=readme&utm_campaign=fricke-register)

Tap the count below a person to see their children. Scroll vertically through large families. Tap a child’s count to follow the next generation, or tap their name to center the tree on them. **Back** restores your place in the list. **Close** returns to the tree. Only children you can view count toward the total.

<img src="screenshots/clara.png" width="300" alt="Clara with her parents above, her husband and daughter below, and a link to nine siblings"> <img src="screenshots/menu.png" width="300" alt="Full-screen menu with expandable chart and list sections">

The theme also changes individual and family pages, the home page, media galleries, surname lists, charts and the review of pending changes. The example records are fictional.

## Print reports

Choose **PDF** in Reports. The theme lays out individual profiles, family groups, ancestor charts, narratives and registers from the elements webtrees generates for the current visitor. It keeps notes with their entries, numbers citations, and moves large branches to continuation pages. On charts, the number beside a parent identifies their position in the pedigree. The parents of person 5 are 10 and 11.

See the fictional [family group](examples/family.pdf), [individual profile](examples/individual.pdf) and [pedigree](examples/pedigree.pdf).

The PDF renderer targets webtrees 2.2.9 with the TCPDF 7.1.5 adapter used on elkin.de. TCPDF 6, third-party reports, right-to-left languages and other themes use the standard renderer. HTML exports use webtrees as before.

## Try it on your own tree

Tested with webtrees 2.2.9. Try a staging copy first. Other versions and third-party modules that replace the same templates may behave differently.

1. Download **fricke_register-1.9.0.zip** from [Releases](https://github.com/managementboy/fricke-register/releases/tag/v1.9.0).
2. Extract it under your webtrees installation's `modules_v4/` directory. Check that the path is `modules_v4/fricke_register/module.php`. If you cloned this repository, copy just the `fricke_register` directory. Keep that folder name.
3. In the webtrees control panel, enable **Fricke Stammbaum** under **Modules → Themes**. Keep your current theme as the default.
4. Choose **Fricke Stammbaum** from the theme menu. On small screens, open **Menu → Theme**. If the theme selector is disabled, check your site settings.
5. Check a public record as a guest and a private record as an authorized user. Try long names, multiple partners and a family with several children.

To revert, select your old theme and disable Fricke Stammbaum. The module needs no database migration or changes to core files.

## Make it yours

Start with the color variables in `resources/register.css`. The theme name appears in `module.php`. The site title comes from your tree. Profiles, the home page and the chart use `views/branches.phtml` and `resources/kin.js`. The mobile navigation lives in `resources/navigation.js`.

Some custom labels have English, German and Spanish variants. Others fall back to English. On a profile, the Tree shortcut takes you to the interactive diagram above the tabs. Changing the focus leaves the profile facts in place. Choose **View profile** to open a relative’s record.

<img src="screenshots/generations.png" width="320" alt="Two branches with two and three generations available above the parents. Two levels are open on the maternal side."> <img src="screenshots/children.png" width="320" alt="A scrollable list of ten children with a link to the next generation below Clara.">

Please use invented examples in bug reports. Leave out personal records, account information and private photographs.

## License and credits

The theme is available under the [GNU General Public License, version 3 or later](LICENSE.md), like webtrees. SPDX identifier `GPL-3.0-or-later`.

Copyright © 2026 Elkin Fricke. Includes templates adapted from [webtrees 2.2.6](https://github.com/fisharebest/webtrees/tree/2.2.6), copyright the webtrees development team. This is an independent project. The software comes without warranty.

Bricolage Grotesque, Inter and JetBrains Mono retain their respective copyrights and SIL Open Font License 1.1 terms in [fonts.css](fricke_register/resources/fonts.css).
