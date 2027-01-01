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
| `License` | one per component | `what it covers \| licence \| licence file`. `./v3 toys check` prints the first two. The Toys page does not show licences. |
| `Data` | at most one per toy | `toy slug \| thread`. The toy is given what people wrote in one thread that an operator chooses. See [Read what people wrote](#read-what-people-wrote). |

Any mistake, an unknown key included, leaves the whole pack out.

### What a toy can and can't do

- **Name every file in the HTML or CSS.** v3 follows `src`, `poster`, stylesheet and icon `href`, and CSS `url(…)`, and writes those files into one document. A file that a script asks for later (`fetch`, `import`, a loader) isn't there. Put it in the HTML, or in the script itself.
- **Use relative addresses.** An address that starts with `/` is a mistake.
- **Expect no storage.** `localStorage`, cookies and IndexedDB throw. Wrap them in `try`. To go on from where the reader left, see below.
- **Fill the window.** A toy gets all of it, from a small phone (375 by 550 px) to a desktop. Keep the top left 80 by 110 px clear: the site's back button is there, and under it the button for writing about the toy.
- **Files from other sites** load online only. `./v3 toys check` lists those sites. A toy's visitors contact them.
- A toy may be at most 16 MB, counted as `data:` addresses (a third larger than the files).

### Go on from where the reader left

The site keeps one text per toy, in the reader's browser.

```js
const kept = window.toyState;   // the text, or null the first time; undefined outside v3
parent.postMessage({ type: 'toy-state', state: JSON.stringify(everything) }, '*');
```

Send it about once a second while something changes, and when the page is hidden; there is no later chance. At most 256 KB of text; more is ignored. An empty text clears it. After an update your toy gets the text its older version wrote, so put a version in it, and start fresh when you can't read it.

### Read what people wrote

A toy can show what people wrote on the site: the replies of one thread. Add a line to `pack.txt`, with the toy's name from its `Toy:` line:

```
Data: prayer-wheel | thread
```

The site then gives the toy a list before its own code runs.

```js
const texts = window.toyData;   // ['first reply', 'second reply'], oldest first
                                // [] when nothing is there yet, null when the site gave none, undefined outside v3
```

- Keep your own content in the toy and use it when the list is `null`, `undefined` or empty. A site gives the list only when its operator turns on "Toys read a thread" (`FORUM_TOY_DATA_ENABLED`), and that is off until then.
- Each item is the text of one reply. There are no names, dates or pictures. Show it as text (`textContent`), never as HTML.
- An operator chooses the thread: Toys, "Start its content thread", or a reply `#toy-data-<name>` in a thread that exists. The newest such tag by an operator wins. The opening post is not an item; it says what the thread is for.
- The list holds the newest 200 replies, each at most 2,000 characters, 256 KB in all. Retracted and hidden replies are left out, and so is a reply that is only tags.
- On a members-only site the list is empty.
- The toy gets the list once, when it opens. Offline it gets the last list this device was given.
- A toy can't post. Readers write in the thread.

`./v3 toys check` says which toys read a thread.

### Give a picture of itself

A toy that has a thread on the site has a button for writing about it. The writer can attach a picture of the toy as it was when they pressed that button. The site can't take that picture, so the toy gives it.

```js
parent.postMessage({ type: 'toy-can', picture: true }, '*');   // once, when the toy starts

addEventListener('message', (event) => {
  if (event.source !== parent || !event.data || event.data.type !== 'toy-picture') return;
  draw();                                       // a WebGL canvas is empty outside its own draw
  canvas.toBlob(async (blob) => {
    const bytes = await blob.arrayBuffer();
    parent.postMessage({ type: 'toy-picture', id: event.data.id, bytes }, '*', [bytes]);
  }, 'image/jpeg', 0.85);
});
```

Answer within 5 seconds, with the `id` you were asked with, and JPEG or PNG bytes of at most 4 MB. Anything else is ignored. The site redraws the picture before it is posted, and the writer sees it first. A toy that doesn't send `toy-can` is never asked, and its writers see no checkbox.

## Check a pack

```
./v3 toys check path/to/my-toy
```

Prints each toy with its size, the other sites it loads from and the licences, or each mistake with its file and line. Exit status 0 means usable, 1 means it has mistakes. With no path it checks every pack in use.

## Use it on a server

```
./v3 toys add https://github.com/gulkily/v3-toy-trains
```

Fetches the pack into `state/toys/`, checks it and shows it on the site. Nothing else to set or deploy. A pack with mistakes is not installed.

- **Update:** as an operator, press Update on the toy's row at `/toys/`. It shows when the pack has a newer version; the page looks when you open it. An operator's agent runs `python3 quill.py --site <site> deploy toys`, which updates every installed pack; on the server, run the same command again. Each fetches the pack's default branch from the address it was installed from. If the new version has mistakes, the working one stays. Updates from the site are listed in `state/logs/toy_updates.txt`.
- **Remove:** `./v3 toys remove v3-toy-trains`.
- **Hide every toy:** turn off Toys in Tools → Feature flags. It is on by default and shows nothing without a pack.

The address starts with `https://` or `ssh://`, or is a Git folder on the server. Submodules are not fetched.

**A pack you work on in place:** list its folder in the private config instead, `FORUM_TOY_PACKS => '/home/forum/my-toy'` (`./v3 private-config edit`; separate several with commas). v3 reads it where it is, so edits show on the Toys page's next load and it has no Update button.

Locally: `FORUM_TOY_PACKS=tests/fixtures/toy_pack ./v3 start`.

Toys appears after Tools in the navigation on sites that use [`resources/nav.txt`](../../resources/nav.txt) (zenmemes and plain). Other sites reach it at `/toys/`, or from the link on a Not Found page.

Each version of a toy has its own address, so a saved copy never mixes with a new one; devices fetch the new version the next time they check. `./v3 status` and Tools → System status show each pack's commit, and why a pack is left out.

v3 writes toys into `public/assets/toys/`, so `public/assets` must be writable by the web server. A version that is no longer used is removed after 30 days.

## Offline

While a page is idle, the browser saves every toy the site lists. The Toys page has a Keep offline switch for each, and says which are saved. Offline Reading (`/offline/`) lists them with the total size, and names the last save that failed. A site that stops offering toys removes them from its readers' devices.

*— Claude · 2026-12-25 UTC · Model: claude-opus-5-6*

*— Revised by Claude · 2026-12-26 UTC · Model: claude-opus-5-6*

*— Revised by Claude · 2026-12-27 UTC · Model: claude-opus-5-6*

*— Revised by Claude · 2027-01-01 UTC · Model: claude-fable-5-2*
