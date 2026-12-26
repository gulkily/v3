# Toy packs

A toy pack holds one or more toys: small pages that run on their own, such as a 3D model train set. It lives in its own folder, usually its own Git repository, and brings its own code and licences. Nothing about it is added to v3. Concept: [toy pack](../concepts/toy_pack.md).

## Make a pack

```
my-toy/
  pack.txt          required: the toys and their licences
  index.html        the toy's page
  vendor/three.min.js
  vendor/three.LICENSE
  icon.png
```

`tests/fixtures/toy_pack/` in the v3 repository is a small working example with two toys. [gulkily/v3-toy-trains](https://github.com/gulkily/v3-toy-trains) is a real one.

### pack.txt

`Key: value` lines; lines starting with `#` are comments.

```
Schema: toy-pack-v1

Toy: trains | Model Train Set | index.html | icon.png | Three trains on three tables.
License: three.js r128 | MIT | vendor/three.LICENSE
```

| Key | Required | Meaning |
| --- | --- | --- |
| `Schema` | yes | Always `toy-pack-v1`. |
| `Toy` | one or more | `slug \| name \| entry file \| icon \| description`. The slug is the address, `/toys/<slug>/`: lowercase letters, digits and hyphens, starting with a letter, at most 40 characters. The entry file is an `.html` file, the icon a square `.png` or `.ico`. The description is one line on the Toys page. |
| `License` | one per component | `what it covers \| licence \| licence file`. The first two show on the Toys page. |

Any mistake, an unknown key included, leaves the whole pack out.

### What a toy can and can't do

- **Name every file in the HTML or CSS.** v3 follows `src`, `poster`, stylesheet and icon `href`, and CSS `url(…)`, and writes those files into one document. A file that a script asks for later (`fetch`, `import`, a loader) isn't there. Put it in the HTML, or in the script itself.
- **Use relative addresses.** An address that starts with `/` is a mistake.
- **Expect no storage.** `localStorage`, cookies and IndexedDB throw. Wrap them in `try`.
- **Fit the frame.** It is about 670 px wide on a desktop, and about 340 by 500 px on a small phone.
- **Files from other sites** load online only. `./v3 toys check` lists those sites. A toy's visitors contact them.
- A toy may be at most 16 MB, counted as `data:` addresses (a third larger than the files).

## Check a pack

```
./v3 toys check path/to/my-toy
```

Prints each toy with its size, the other sites it loads from and the licences, or each mistake with its file and line. Exit status 0 means usable, 1 means it has mistakes. With no path it checks every pack in `FORUM_TOY_PACKS`.

## Use it on a server

1. Clone the pack next to the v3 checkout: `git clone <pack repository> /home/forum/my-toy`.
2. `./v3 toys check /home/forum/my-toy`.
3. `./v3 private-config edit` and set `FORUM_TOY_PACKS => '/home/forum/my-toy'`. Separate several folders with commas.
4. Turn on Toys in Tools → Feature flags (`FORUM_TOYS_ENABLED`, off by default), then deploy.

Locally: `FORUM_TOYS_ENABLED=true FORUM_TOY_PACKS=tests/fixtures/toy_pack ./v3 start`.

Toys appears after Tools in the navigation on sites that use [`resources/nav.txt`](../../resources/nav.txt) (zenmemes and plain). Other sites reach it at `/toys/`, or from the link on a Not Found page.

**Changing a toy:** `git pull` in the pack. The Toys page follows on its next load. Each version has its own address, so a saved copy never mixes with a new one; devices fetch the new version the next time they check. `./v3 status` and Tools → System status show each pack's commit, and why a pack is left out.

v3 writes toys into `public/assets/toys/`, so `public/assets` must be writable by the web server. A version that is no longer used is removed after 30 days.

## Offline

While a page is idle, the browser saves every toy the site lists. The Toys page has a Keep offline switch for each, and says which are saved. Offline Reading (`/offline/`) lists them with the total size, and names the last save that failed. A site that stops offering toys removes them from its readers' devices.

*— Claude · 2026-12-25 UTC · Model: claude-opus-5-6*
