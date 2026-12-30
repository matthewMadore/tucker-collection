# Feature: Public Gallery, Publishing and Accounts

The site has two sides backed by the same app and database:

- **Public** (no login): a gallery of published pieces at `/` and a page
  per piece at `/art/{artPiece}/{slug}` (e.g.
  `/art/10/extended-scene-sideshow-bob-the-simpsons`).
- **Admin** (logged in): the dashboard, uploads and per-piece status
  controls, all under `/admin` (`/admin`, `/admin/art-pieces/...`,
  `/admin/settings/...`); the old addresses (`/dashboard`, ...) redirect
  permanently.

A piece's `status` is the only link between them: drafts are admin-only;
every other status is public.

**Status (2026-12-27):** live at https://thetuckercollection.com, with
the "under construction" banner up and selling on in Stripe **test**
mode ([checkout.md](checkout.md)). Registration is closed; accounts are
created from the command line.

## Behavior

- **Statuses:** Draft, Published, On hold, Sold. New pieces start as
  Draft. The admin detail page has one button per status; the current
  one is highlighted. Changing it flashes a toast ("Status changed to
  Published.") and, for non-drafts, shows a "View public page" link.
  Only moves the state machine allows are enabled (below).
- **No typed title:** a piece's name is built from its show and short
  description ("The Simpsons: The family on the couch"; either alone; or
  "Untitled piece") whenever it's added or edited
  ([ArtPiece::nameFrom()](../../app/Models/ArtPiece.php)), so the add and
  edit forms have no Name box. Never the characters: they're the filters'
  tags, shown on the piece's page (under the show, as filter links) and in
  the admin, not on the gallery's cards or in the name. The public site
  doesn't show the name as text (cards show the show, then the
  description); it's
  the browser tab's title, the piece page's screen-reader heading, the web
  address (/art/13/the-simpsons-the-family-on-the-couch), and what the
  admin pages, emails, Sales and Stats call the piece. The titles typed
  before this were moved to the top of each description (migration
  `move_art_piece_titles_into_descriptions`); names built from the
  characters were rebuilt (`rebuild_art_piece_names_without_characters`).
- **Editing:** **Edit details** on the admin detail page turns the price,
  show, characters and description into a form (Save / Cancel). Saving flashes
  "Art piece updated." Orders keep their own name and price snapshots,
  so editing never changes an existing order. Photos are added,
  rotated, replaced and removed in the **Photos** section
  ([image-upload.md](image-upload.md#editing-photos-after-creation)).
- **Deleting:** **Delete piece** asks for confirmation, then removes the
  piece, its image rows and its image files, and returns to the
  dashboard with "Art piece deleted." A piece that was ever on an order
  (even a refunded or cancelled one) can't be deleted; the page says so
  and suggests Draft to hide it.
- **Gallery-only mode** (`SHOP_ENABLED=false`, the default): prices still
  show, but the Buy button is hidden, checkout returns 404, and the admin
  menu has no Sales item. Set `SHOP_ENABLED=true` to sell.
- **Contact:** a **Contact** button next to About opens `/contact`, a
  one-way form (name, email, topic, message): replies happen by email.
  (Quick questions go to the chat, below; what it can't answer, it sends
  here with the question filled in.) Each piece page has **Ask about this piece**, which opens the
  form with the piece filled in (`/contact?piece=12`, drafts ignored) and
  "I'd like to buy something" chosen. Messages are saved
  (`contact_messages`) and listed newest first on the admin **Messages**
  page (opening it marks them read), and queued as an email to every admin
  with Reply-To set to the visitor. Until outgoing mail is set up
  (`MAIL_MAILER=log`), the Messages page is where they're read. Spam: 3
  messages a minute and 20 a day per IP, plus a hidden "website" honeypot
  field that only bots fill in.
- **"Site under construction" banner** (`SHOP_UNDER_CONSTRUCTION`, on by
  default): "Site under construction: pieces aren't for sale yet." at the
  top of every public page. It's separate from selling, so it can stay up
  while checkout is tested; set `SHOP_UNDER_CONSTRUCTION=false` on launch
  day.
- **Public gallery:** published and held pieces in the **admin's ranking**
  (sold pieces only appear under the **Sold** filter), loaded 24 at a time with endless scroll (below), on a white page
  with a faint paper grain (`bg-paper` in [app.css](../../resources/css/app.css)).
  The public pages always stay white: [PublicLayout](../../resources/js/layouts/PublicLayout.vue)
  is wrapped in `.always-light`, which re-applies the light colors and turns
  off `dark:` styles inside it, so dark mode only affects the admin pages.
  Cards are described under **Cards** below
  ([GalleryCard.vue](../../resources/js/components/GalleryCard.vue)); a
  scene's card has a **Scene** tag on its photo. Held pieces stay in the
  gallery (marked "On hold"); sold ones move to the **Sold** filter.
- **Gallery ranking:** each card on the admin dashboard has a **Gallery
  rank** box. Typing 2 and pressing **Move** puts the piece at #2, and the
  pieces from #2 on move down one; a number past the end puts it last
  among the ranked pieces; an empty box unranks it. Ranks stay 1, 2, 3...
  with no gaps (removing or deleting a ranked piece closes its place up).
  Ranked pieces show first, then the unranked ones in the admin's order
  (below); a new upload, or a piece just unranked, goes to the front of
  the unranked, right after the ranked ones. The dashboard lists pieces
  in the same order and shows each rank (#2) on the photo. Moves are
  serialized with a Postgres advisory lock, a deferred unique constraint
  guarantees no two pieces share a rank, and reranking doesn't change
  `updated_at` (the Sold list sorts by it)
  ([ArtPiece::moveToGalleryPosition()](../../app/Models/ArtPiece.php)).
- **Reorder mode (dashboard):** a **Reorder** button swaps the cards for
  a list of every piece (all pages) as small rows: photo, name, rank, and
  a dotted handle on the right to drag by (SortableJS, mouse and touch;
  [ReorderList.vue](../../resources/js/components/ReorderList.vue)). The
  handle drags at once and the rows hold no links, so iPhone's long-press
  menus never get in the way; swiping elsewhere scrolls. The cards
  themselves don't drag. A drag only reorders, never ranks or unranks: a
  ranked piece takes the rank where it's dropped (dropped among the
  unranked, it snaps to the last rank); an unranked piece takes its place
  among the unranked (dropped in front of a ranked one, it snaps to the
  front of the unranked)
  ([galleryRank.ts](../../resources/js/lib/galleryRank.ts)). The row
  moves at once, then the server's saved order replaces the list. Moves
  within the unranked are logged on the Activity page ("moved", unranked
  order 3 → 1). **Done** returns to the cards.
- **Series:** the show a piece comes from ([Series](../../app/Models/Series.php),
  e.g. The Simpsons). In the add and edit forms, **Series** is a text box
  that suggests existing series; typing a new name creates one on save.
  Names match by slug, so "the simpsons " reuses "The Simpsons".
- **Filter:** one **Filter** button opens a menu. It sits on its own row
  at the top right, above the art (never over a piece). The menu: **All**,
  then a **Series** section (one item per series with pieces in the
  gallery, alphabetically), then a **Characters** section (one item per
  character in a gallery piece, alphabetically), then **Scenes** (shown
  once a gallery piece is a scene) and **Sold** (only sold pieces, most
  recently sold first; shown once anything has sold). A sold piece's own
  page still works and says "Sold". A new series appears automatically
  once one of its pieces is published. Items link to `/?series=<slug>`,
  `/?character=<slug>`, `/?show=scenes` or `/?show=sold`, so a filtered
  gallery has its own address; the button shows the current choice.
  Unknown values show everything. The chat can also filter for a
  visitor ([chat.md](chat.md)).
- **Sort:** a **Sort** button next to Filter: **Featured** (the ranking
  above; on the Sold list it reads **Recently sold**) or **Most viewed**
  (`?sort=most-viewed`). It works with any filter, and each keeps the
  other: changing the filter keeps the sort and vice versa. Most viewed
  uses each piece's views over the Stats period, which the analytics
  pipeline writes to `art_piece_view_counts` when it publishes (bots and
  double-fires removed); ties, and pieces nobody viewed, keep the usual
  order, so before the pipeline's first run it's the same as Featured
  ([GallerySort](../../app/Enums/GallerySort.php),
  `ArtPiece::mostViewed()`).
- **Characters:** who appears in a piece
  ([Character](../../app/Models/Character.php), e.g. Sideshow Bob). A
  piece can have several. In the add and edit forms, **Characters** takes
  one name at a time: type it and press Enter (or a comma); existing
  characters are suggested, a new name creates one on save, repeats are
  ignored, and a name left typed in the box is still saved. Each shows as
  a chip with a remove button ([NamesInput.vue](../../resources/js/components/NamesInput.vue)).
  Names match by slug, like series, and are at most 60 characters. A
  piece's public page lists its characters, each linking to the gallery
  filtered to them. The `filter_used` event records a character as
  `character:<slug>`, since a character and a series can share a slug.
- **Endless scroll:** there are no page links. The gallery prop is an
  Inertia scroll prop (`Inertia::scroll()` in
  [GalleryController](../../app/Http/Controllers/GalleryController.php));
  `<InfiniteScroll>` loads the next 24 as the visitor nears the bottom and
  appends them, keeping the filter, with a spinner while loading.
  The address bar doesn't change while scrolling.
- **Cards:** the same cards and grid as the admin dashboard (one per row on
  phones, three across from tablets up, the same page width), with the
  Filter button on its own row above them. Each card shows the photo in a
  16:9 box, then the show, the characters, and the price (sold and held
  pieces say "Sold" / "On hold") with the number of images ("4 images")
  on the same row; no title and no status tag
  ([ArtPieceCardText.vue](../../resources/js/components/ArtPieceCardText.vue),
  shared with the dashboard's cards).
- **First photos load first:** the pages are built in the browser, so a
  photo normally can't start downloading until the JavaScript has run.
  The server lists the first two gallery photos (and, on a piece page,
  the photo it opens on) as `<link rel="preload">` in the HTML's head
  ([app.blade.php](../../resources/views/app.blade.php)), so the browser
  fetches them alongside the JavaScript (with the same `srcset` choices
  as the cards: [image-upload.md](image-upload.md#smaller-copies-thumbnails)).
  The first row of cards loads
  its photos right away; the rest lazily, as they scroll near. Measured
  on a throttled phone: the gallery's main photo appeared 15% sooner
  (1.72 s → 1.46 s), a piece page's 34% sooner (2.24 s → 1.47 s).
- **Public piece page:** all images with a thumbnail strip, price and
  description. A draft returns 404, the same as a missing piece, so its
  existence isn't revealed.
- **Piece URLs:** `/art/10/extended-scene-sideshow-bob-the-simpsons`. The
  number finds the piece; the words are its name in lowercase, joined by
  hyphens (the web's convention, and search engines read them as
  separate words), cut at a whole word after 80 characters
  (`ArtPiece::slug()`, `publicUrl()`). `/art/10` alone, or old words after
  a rename, redirect permanently (301) to the current URL, so shared
  links keep working; a draft returns 404 first, so a redirect never
  reveals its name. `?photo=3` opens the page on the third photo, and
  the address bar follows the photo shown (without adding Back-button
  steps), so a copied link opens on the same drawing.
- **Scenes:** a piece can be marked **This is a scene** in the add and
  edit forms (a set of drawings from one scene, as one listing, with the
  drawings as its photos). A scene shows a **Scene** tag on its card and
  page, its URL says scene (`/art/10/scene-...`, unless its name already
  does), and the Filter menu offers **Scenes** (`?show=scenes`) once a
  gallery piece is one. It's only a label and a filter: pieces aren't
  grouped together.
  An earlier version grouped separate pieces into scenes (storyboards)
  shown together; it was removed because entering each drawing as its
  own piece was too much work (migration `drop_scenes`), and the label
  replaced it.
- **Chat:** an **Ask** button on every public page answers from the
  store's FAQ, offers to filter the gallery, then asks an AI that sees
  only public information, and otherwise sends the question to the
  store. The admins write its answers under **Chat answers** and read
  what people asked: [chat.md](chat.md).
- **Stats:** a public **Stats** page with the site's real numbers
  (visitors, views, popular pieces, filters, devices), published hourly
  by the analytics pipeline ([analytics](../../analytics/README.md)).
  Admins' own visits aren't counted (the browser sends no events while
  someone is logged in), and admins can tap **Update analytics now**.
- **Code:** a **Code** link in both headers (a `</>` icon on phones)
  opens the site's source on GitHub in a new tab.
- **Accounts:** sign-up is disabled (`/register` is 404). Anyone with an
  account can manage every piece; only the people who run the site have
  accounts. Accounts can't be deleted from the site either
  (the starter kit's "Delete account" was removed: with two admins, a
  mistaken tap would lock one out); create them with `app:create-user`.
- **About page:** the admins edit it from **About page** in the admin
  menu, built for a phone (one column, 16px text so iPhone doesn't zoom,
  a full-width Save): the heading, the text (an empty line starts a new
  paragraph) and the photo caption. Saving updates the public page at
  once, no deploy, and the change shows on the Activity page. The text
  lives in the `site_pages` table
  ([AboutPageController](../../app/Http/Controllers/AboutPageController.php)).
- **Activity (audit trail):** the **Activity** page lists, newest first,
  every admin change with who made it, when, from which IP, and what
  changed (before → after): adding, editing, deleting, status, gallery
  rank and photo changes, shipping and refunding orders, and account
  events (logins and logouts, profile and password changes, password
  resets, two-factor on or off). Entries are never edited, and they keep
  the admin's name and the piece's name so they still read correctly
  after either is deleted ([AuditLog](../../app/Services/AuditLog.php)).
  Passwords and tokens are never recorded. **Failed logins** and
  **lockouts** aren't entries (nobody is logged in to attribute them to);
  they go to the log as warnings, with the email masked
  (`gi***@example.com`) and the IP.
- **iPhone:** Safari → Share → **Add to Home Screen** installs the site
  as a full-screen app (with the store picture as its icon, opens at
  `/admin`; icons added before then open `/dashboard`, which redirects). The upload
  dialog says "Tap to choose photos" on touch screens.

## Routes

| Method     | Path                                            | Name                                 | Access                     | Handler                                                                                            |
| ---------- | ----------------------------------------------- | ------------------------------------ | -------------------------- | -------------------------------------------------------------------------------------------------- |
| GET        | `/`                                             | `home`                               | public                     | [GalleryController::index](../../app/Http/Controllers/GalleryController.php#L34)                   |
| GET        | `/art/{artPiece}/{slug?}`                       | `gallery.show`                       | public, non-draft          | [GalleryController::show](../../app/Http/Controllers/GalleryController.php#L110)                   |
| GET        | `/admin/art-pieces/{artPiece}`                  | `art-pieces.show`                    | auth + verified            | [ArtPieceController::show](../../app/Http/Controllers/ArtPieceController.php#L52)                  |
| PATCH      | `/admin/art-pieces/{artPiece}`                  | `art-pieces.update`                  | auth + verified            | [ArtPieceController::update](../../app/Http/Controllers/ArtPieceController.php#L115)               |
| DELETE     | `/admin/art-pieces/{artPiece}`                  | `art-pieces.destroy`                 | auth + verified            | [ArtPieceController::destroy](../../app/Http/Controllers/ArtPieceController.php#L147)              |
| PATCH      | `/admin/art-pieces/{artPiece}/status`           | `art-pieces.status.update`           | auth + verified            | [ArtPieceController::updateStatus](../../app/Http/Controllers/ArtPieceController.php#L80)          |
| PATCH      | `/admin/art-pieces/{artPiece}/gallery-position` | `art-pieces.gallery-position.update` | auth + verified            | [ArtPieceController::updateGalleryPosition](../../app/Http/Controllers/ArtPieceController.php#L95) |
| GET        | `/admin`                                        | `dashboard`                          | auth + verified            | [ArtPieceController::index](../../app/Http/Controllers/ArtPieceController.php#L29)                 |
| GET        | `/about`                                        | `about`                              | public                     | [AboutPageController::show](../../app/Http/Controllers/AboutPageController.php#L21)                |
| GET / PUT  | `/admin/about`                                  | `about.edit / about.update`          | auth + verified            | [AboutPageController::edit](../../app/Http/Controllers/AboutPageController.php#L32)                |
| GET / POST | `/contact`                                      | `contact / contact.store`            | public (POST rate-limited) | [ContactController::show](../../app/Http/Controllers/ContactController.php#L32)                    |
| GET        | `/admin/messages`                               | `messages.index`                     | auth + verified            | [ContactMessageController::index](../../app/Http/Controllers/ContactMessageController.php#L17)     |
| GET        | `/admin/activity`                               | `activity.index`                     | auth + verified            | [AuditEntryController::index](../../app/Http/Controllers/AuditEntryController.php#L16)             |
| GET        | `/stats`                                        | `stats`                              | public                     | [StatsController::show](../../app/Http/Controllers/StatsController.php#L24)                        |
| POST       | `/admin/stats/refresh`                          | `stats.refresh`                      | auth + verified            | [StatsController::refresh](../../app/Http/Controllers/StatsController.php#L55)                     |

The chat's routes are in [chat.md](chat.md#routes); the old admin
addresses (`/dashboard`, `/art-pieces/...`, `/sales`, ...) redirect
permanently to their `/admin` ones ([AdminUrlsTest](../../tests/Feature/AdminUrlsTest.php)).

Defined in [routes/web.php](../../routes/web.php#L23).

## Call chain: publishing a piece

| #   | Location                                                                                   | Responsibility                                                                                                                                 |
| --- | ------------------------------------------------------------------------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------- |
| 1   | [art-pieces/Show.vue:124](../../resources/js/pages/art-pieces/Show.vue#L124)               | `changeStatus()` sends `PATCH /admin/art-pieces/{id}/status` with `{ status }` via `useForm`.                                                  |
| 2   | [routes/web.php:49](../../routes/web.php#L49)                                              | Inside the `auth` + `verified` group: guests are redirected to login.                                                                          |
| 3   | [UpdateArtPieceStatusRequest.php](../../app/Http/Requests/UpdateArtPieceStatusRequest.php) | `Rule::enum(ArtPieceStatus::class)`: anything else fails with "The selected status is invalid." A piece with an open order is refused (below). |
| 4   | [ArtPieceController.php:88](../../app/Http/Controllers/ArtPieceController.php#L88)         | Saves the status, flashes the toast, redirects back. Inertia reloads the page props.                                                           |
| 5   | Postgres                                                                                   | The `status_valid` CHECK constraint rejects unknown values even if application validation is bypassed.                                         |

## Call chain: a visitor opens the gallery

| #   | Location                                                                         | Responsibility                                                                                                                               |
| --- | -------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------- |
| 1   | [routes/web.php:23](../../routes/web.php#L23)                                    | Public route, no middleware beyond `web`.                                                                                                    |
| 2   | [GalleryController.php:45](../../app/Http/Controllers/GalleryController.php#L45) | `ArtPiece::inGallery()` (or only sold pieces for `?show=sold`), filters, images eager-loaded in `position` order, the ranking, 24 at a time. |
| 3   | [ArtPiece.php:142](../../app/Models/ArtPiece.php#L142)                           | The `inGallery` scope: `WHERE status IN ('published', 'held')`. A piece's own page uses `visibleToPublic` (sold too).                        |
| 4   | [gallery/Index.vue](../../resources/js/pages/gallery/Index.vue)                  | Renders inside [PublicLayout.vue](../../resources/js/layouts/PublicLayout.vue) (logo, Log in / Dashboard).                                   |

## Key decisions

- **One source of truth for statuses:** [ArtPieceStatus.php](../../app/Enums/ArtPieceStatus.php)
  holds the values, labels and `isPublic()`. The model casts `status` to
  it, validation uses `Rule::enum`, and the admin page gets its buttons
  from `ArtPieceStatus::options()`. The values match the database CHECK
  constraint.
- **Status state machine:** `allowedTransitions()` on the enum lists
  every legal move; anything else is illegal. Two shared traits implement
  it for every status in the app (pieces, orders, payments):
  [HasStatusTransitions](../../app/Concerns/HasStatusTransitions.php) on
  the enum (`canTransitionTo()`), and
  [TransitionsStatus](../../app/Concerns/TransitionsStatus.php) on the
  model (`transitionTo($status, [extra columns])`, which throws on an
  illegal move and saves nothing). The admin request rejects an illegal
  move with "Can't change status from Sold to Draft."
- **Open orders lock the status buttons:** while a piece has an order
  item that isn't voided (a checkout in progress, or a paid or shipped
  order), checkout, hold expiry, shipping and refunds own its status. The
  buttons are disabled with a link to Sales, and the request refuses any
  change ([ArtPiece::hasOpenOrder()](../../app/Models/ArtPiece.php)).
  Otherwise, relisting a held piece mid-checkout would let a second buyer
  collide with the first. Cancelled and refunded orders void their item,
  so after a shipped piece is refunded and returned, Sold → Published
  relists it.

    | From      | Allowed to                        |
    | --------- | --------------------------------- |
    | Draft     | Published, Sold (offline sale)    |
    | Published | Draft, On hold, Sold              |
    | On hold   | Published, Sold                   |
    | Sold      | Published (relist after a refund) |

- **Ordered pieces are sales records:** `order_items.art_piece_id` is
  `ON DELETE RESTRICT`, so a piece on any order, live or voided, is kept
  for the sales history. [ArtPieceController::destroy](../../app/Http/Controllers/ArtPieceController.php#L147)
  checks first and returns a readable error instead of a database
  exception. Draft hides such a piece from the public. Image files are
  deleted after the rows (the cascade removes the image rows), so a
  failed delete never leaves rows pointing at missing files.
- **Shared image viewer:** [ArtPieceImageGallery.vue](../../resources/js/components/ArtPieceImageGallery.vue)
  is used by both the admin and public piece pages.
- **Closed registration over an admin role:** with two accounts, created
  by the owner, an `is_admin` flag adds nothing yet. Fortify's
  registration feature is removed in [config/fortify.php](../../config/fortify.php#L150),
  and [CreateUserCommand.php](../../app/Console/Commands/CreateUserCommand.php)
  (`php artisan app:create-user`) creates verified accounts. It marks the
  email verified because the person running it is the account owner, and
  outgoing mail isn't configured yet.
- **Installable web app, not an App Store app:** a
  [web app manifest](../../public/manifest.webmanifest) and the iPhone
  meta tags in [app.blade.php](../../resources/views/app.blade.php#L38)
  give a home-screen icon and full-screen launch with no extra build or
  review process. Icons: `apple-touch-icon.png` (180), `icon-192.png` and
  `icon-512.png`, all made from the store picture (below).

## Tests

- [GallerySeriesTest.php](../../tests/Feature/GallerySeriesTest.php):
  gallery order by series then newest, unassigned last; setting, changing
  and clearing a series; unknown series rejected by validation and by the
  database; the admin pages get the series choices; filtering by a series,
  unknown or missing filters showing everything, and the next
  endless-scroll batch keeping the filter.
- [GalleryTest.php](../../tests/Feature/GalleryTest.php): public listing
  excludes drafts; held/sold labels; cover image is the first by
  position; public piece page; drafts 404.
- [GalleryPositionTest.php](../../tests/Feature/GalleryPositionTest.php)
  and [GallerySortTest.php](../../tests/Feature/GallerySortTest.php): the
  admin's ranking (insert at #2, past the end, unrank, no gaps) and
  Featured / Most viewed with every filter.
- [CharacterTest.php](../../tests/Feature/CharacterTest.php) and
  [SceneTest.php](../../tests/Feature/SceneTest.php): characters and
  scenes in the forms, the filters, tags and URLs.
- [PieceUrlTest.php](../../tests/Feature/PieceUrlTest.php) and
  [AdminUrlsTest.php](../../tests/Feature/AdminUrlsTest.php): piece URLs
  (words, long names, 301 redirects, drafts, `?photo=`), the `/admin`
  addresses and the redirects from the old ones.
- [AboutPageTest.php](../../tests/Feature/AboutPageTest.php),
  [ContactTest.php](../../tests/Feature/ContactTest.php),
  [AuditTrailTest.php](../../tests/Feature/AuditTrailTest.php) and
  [StatsPageTest.php](../../tests/Feature/StatsPageTest.php): the About
  editor, the contact form and Messages page, the Activity page, and the
  Stats page.
- [SharedPropsTest.php](../../tests/Feature/SharedPropsTest.php) and
  [SecurityHeadersTest.php](../../tests/Feature/SecurityHeadersTest.php):
  what every page receives, and the browser security headers.
- [ArtPieceStatusUpdateTest.php](../../tests/Feature/ArtPieceStatusUpdateTest.php):
  guests redirected; publishing persists and flashes a toast; unknown
  status rejected.
- [ArtPieceEditDeleteTest.php](../../tests/Feature/ArtPieceEditDeleteTest.php):
  guests can't edit or delete; editing saves details, converts the price
  to cents, turns an empty description into an empty string, rejects
  invalid input and leaves order snapshots alone; deleting removes the
  piece, image rows and files; ordered pieces (open or refunded) are
  refused with their files kept; the page's `can_delete` flag.
- [RegistrationClosedTest.php](../../tests/Feature/RegistrationClosedTest.php):
  the register page and endpoint are 404 and create no user.
- [CreateUserCommandTest.php](../../tests/Feature/CreateUserCommandTest.php):
  creates a verified user who can log in; rejects a duplicate email.
- [ArtPieceShowTest.php](../../tests/Feature/ArtPieceShowTest.php): the
  admin page receives the status options.
- The chat's tests: [chat.md](chat.md#tests).
- Manually verified at iPhone size (Playwright, Chrome mobile
  emulation): every status button, upload and submit, gallery and
  navigation links. Not yet verified on a real iPhone: Add to Home
  Screen and HEIC photo uploads.

## Open items

1. **Real-device check.** HEIC uploads from an iPhone haven't been
   tested on purpose (Gina manages the store from her phone, so it's
   used daily, but no HEIC-specific check was recorded).
2. **Branding.** The logo, browser tab icon and home-screen icons are a
   square crop of the store's eBay profile picture (a framed SpongeBob
   SquarePants movie poster from the collection): `public/logo.webp`
   ([AppLogoIcon.vue](../../resources/js/components/AppLogoIcon.vue)),
   `favicon.ico`/`favicon.png`, `apple-touch-icon.png`, `icon-192.png`,
   `icon-512.png`. It shows the show's own logo, which may draw trademark
   complaints if the store looks official; a logo of the store's own can
   replace these files.
3. **Location metadata.** Stripped on upload
   ([image-upload.md](image-upload.md#behavior)).
4. **Reordering photos.** Photos can be added, rotated, replaced and
   removed, but not reordered, so the cover is always the first photo
   uploaded that's still there.
5. **Admin page layout on phones.** Pieces with many images push the
   status buttons below the thumbnail strip.
