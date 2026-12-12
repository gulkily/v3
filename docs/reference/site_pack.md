# Site packs

A site pack is one site's identity kept outside the v3 checkout: its name, themes, About page, icon and a little copy, in a folder of plain-text files (usually its own Git repository). A server named `FORUM_SITE_PACK` shows that site; nothing about it has to be added to v3. Concept: [site pack](../concepts/site_pack.md).

## Make a pack

A pack is a folder like this:

```
my-pack/
  pack.txt          required: the site's settings
  about.txt         optional: the About page
  themes/
    garden.css      one stylesheet per theme (a dark theme may share its light one's)
  favicon.png       optional: the icon named by Favicon:
```

A complete working example is `tests/fixtures/site_pack/` in the v3 repository.

### pack.txt

`Key: value` lines; lines starting with `#` are comments. The first setting is the format:

```
Schema: site-pack-v1

Site-ID: testgarden
Display-Name: Test Garden
App-Name: Test Garden
Default-Theme: auto
Auto-Light: garden
Auto-Dark: gardennight

Theme: garden | Garden | light | gardennight
Theme: gardennight | Garden Night | dark | garden
Permitted-Theme: light
Permitted-Theme: dark

Favicon: favicon.png
Calendar-Time-Zone: America/New_York
Site-Description: A small test site loaded from a site pack.
Busy-Title: Test Garden is resting
Busy-Text: Come back in a minute.
```

| Key | Required | Meaning |
| --- | --- | --- |
| `Schema` | yes | Always `site-pack-v1`. |
| `Site-ID` | yes | The site's ID: lowercase letters, digits and hyphens, starting with a letter. It can't be a site v3 ships (`plain`, `zenmemes`, `chouse`, `qdb`, `mitrapclub`, `jetlag`). Browsers keep this site's preferences and offline copies under it. |
| `Display-Name` | yes | The site's name in the header, page titles and About. |
| `App-Name` | no | The name under the home-screen icon; defaults to `Display-Name`. |
| `Theme` | one or more `Theme` or `Permitted-Theme` lines | A theme of the pack's own: `name \| label \| light or dark \| counterpart`. The name is lowercase letters and digits and can't be a built-in theme's. The counterpart (optional) is the theme in the other mode; the menu pairs them, and a theme with no `themes/<name>.css` uses its counterpart's file. |
| `Permitted-Theme` | | A built-in theme the site also offers, by name (`light`, `dark`, `gloss`, …). One per line. |
| `Default-Theme` | no | `auto` (follow the device) or one of the site's themes. Defaults to `auto`. |
| `Auto-Light`, `Auto-Dark` | no, as a pair | What `auto` shows on a light or dark device. Without them, `auto` uses Light and Dark. |
| `Favicon` | no | A `.ico` or `.png` file in the pack's top folder. Without it the site uses the plain icon. |
| `Calendar-Time-Zone` | no | The calendar's time zone, as a name like `America/New_York`. |
| `Site-Description` | no | One sentence saying what the site is: on About, the first-visit intro and `/llms.txt`. |
| `Busy-Title`, `Busy-Text` | no | The heading and message of the page shown while the site is rebuilding. |

An unknown key is a warning, not a mistake, so a pack written for a later version still loads.

### Themes

Each `Theme` needs `themes/<name>.css`, or its counterpart's file. Scope every rule to the theme's name so it only applies when that theme is chosen, and set the same colour variables the built-in themes set (`public/assets/theme-dark.css` is a short example):

```css
:root[data-theme="garden"],
.theme-menu__option[data-theme-option="garden"] {
  color-scheme: light;
  --body-background: var(--page-bg);
  --page-bg: #f4f8ef;
  --ink: #1f2a1a;
  --ink-soft: #4d6340;
  --line: #b9cfa8;
  --panel: #fbfdf8;
  /* …and --input-bg, --button-bg, --button-alt-bg, --active-bg, --active-ink, --active-line, --active-ring */
}
```

The second selector colours the theme's own entry in the theme menu. The test pack's `themes/garden.css` sets both of its themes in full. The [theme development guide](../runbooks/theme_development_guide.md) explains the variables and selectors further; a pack theme works the same way as a built-in one.

### about.txt

The About page, in the same format as the MIT Rap Club's (`resources/about/mitrapclub.txt`): `Schema: about-v1`, optional `Link: <label> <address>` lines, a `---` line, then paragraphs separated by blank lines. Paragraphs may use `<strong>` and `<a href="…">`; they're shown as written, so keep the file in a repository only trusted people can change.

## Check a pack

```
./v3 pack check path/to/my-pack
```

Prints what the pack holds (site, themes and their stylesheets, About, icon, the files it serves), or each mistake with its file and line, and the pack's Git commit. Exit status 0 means usable, 1 means it has problems. With no path it checks the pack `FORUM_SITE_PACK` names.

## Use it on a server

1. Clone the pack next to the v3 checkout: `git clone <pack repository> /home/forum/my-pack`.
2. `./v3 pack check /home/forum/my-pack`.
3. `./v3 private-config edit` and set `FORUM_SITE_PACK => '/home/forum/my-pack'` (an absolute path).
4. Deploy now, or reload `./v3 start` locally (an environment variable works too, and may be relative to the checkout: `FORUM_SITE_PACK=tests/fixtures/site_pack ./v3 start`).

While the pack loads, it is the site and `FORUM_SITE_ID` is ignored. `./v3 status` shows the pack's folder and commit; Tools → System status shows its name and commit.

**Changing it later:** `git pull` in the pack. Live pages read the pack on each request, so the change shows on the next page load; pages baked into static files change at the next deploy or `./v3 build-static`. The pack's stylesheets and icon are copied into `public/assets/` as `pack-<file>` when the pack loads (a file is rewritten only when it changed); `public/assets` must be writable by the web server.

**When it doesn't load:** the site shows `plain`, never a blank page. `./v3 status` prints `WARN  Site pack not in use; the site shows plain.` with the reason, and Tools → System status says the same with a Details block listing each mistake. Run `./v3 pack check`, fix what it names, and reload. Unsetting `FORUM_SITE_PACK` brings back the site `FORUM_SITE_ID` names.

**Privacy:** Tools shows the pack's name and commit but not its folder path, since a folder name can name a private site; `./v3 status` on the server shows the path.

## Limits of this version

- A pack sets one site's identity: name, themes, About, icon, description and busy copy. Other per-site settings (board layout, nav, invite limits, page themes) keep the plain site's values.
- One pack per server.
- Pack icons aren't fingerprinted (like the built-in favicons), so browsers may keep an old icon for a while.
