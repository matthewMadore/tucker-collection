# Feature: Art Piece Image Upload

Images are attached to an art piece through a drag-and-drop zone in the
dashboard's "Add Art Piece" dialog. They are uploaded with the form in a
single multipart request, stored on a filesystem disk, and their paths
are saved in `art_piece_images`.

**Status (2026-12-27):** live, on the server's `public` disk (photos
and their smaller copies). S3 is not set up yet, so the photos have no
off-server copy until backups exist (see Open items). Published pieces'
images are shown on the public site; see [public-gallery.md](public-gallery.md).

## Behavior

- Accepts JPG, PNG and WebP: up to 19 images per piece, 10 MB per
  image, 80 MB in total.
- Limits are enforced when files are added, before anything is uploaded.
  The type is checked by file extension, since browsers sometimes report
  an empty MIME type for real images.
  A file isn't added if it's the wrong type, over 10 MB, past the 19th
  image, or would push the total over 80 MB. A notice names what was
  skipped and why (for the total, it also shows how much space is left).
  When either the count or the total is reached, the drop zone is
  disabled. Server-side validation still applies to every request.
- Each preview has **↺ Left / Right ↻** buttons to turn the photo before
  saving. The preview turns right away; the form sends `rotations[i]`
  (0, 90, 180 or 270, clockwise) with `images[i]`, and the server turns the
  photo while stripping its metadata (one re-encode, full quality, color
  profile kept), so the stored photo and its smaller copies are already
  upright.
- Each preview shows the file name, type and size (e.g.
  "JPEG · 4.2 MB").
- A summary shows both limits and a meter: "3 of 19 images · 14.2 MB
  of 80.0 MB", plus "N% full". The percentage is whichever limit is
  closer to being reached, `max(count / max_images, size / max_total)`,
  so it reads 100% when either one is.
- Previews are rendered locally (`URL.createObjectURL`) before upload.
  Each one can be removed.
- Upload progress is shown during submit. On success the dialog
  closes and a toast is flashed. Validation errors are shown per field
  and per image (`images.N`).
- Image order in the form sets `art_piece_images.position`.
- Requires an authenticated user with a verified email. Registration is
  closed, so only accounts created with `app:create-user` can upload.
- On touch screens the drop zone reads "Tap to choose photos"
  (Tailwind `pointer-coarse:`); tapping opens the photo picker.
- **Photo metadata is removed on upload.** Phone photos embed EXIF data,
  usually including the GPS location they were taken at; the images are
  public, so the server rewrites each one without it (Imagick
  `stripImage()`). The EXIF rotation tag goes too, so the rotation is
  applied to the pixels first (`autoOrient()`), and the ICC colour
  profile is put back so wide-gamut (Display P3) photos of art keep their
  colours. Needs the PHP `imagick` extension on the server.

## Supported image types

Uploaded files are shown to visitors as-is, in an `<img>` tag. So a type
is accepted only if (1) every major browser can display it, (2) it suits
photographs of artwork, and (3) it's safe to serve back to visitors.
JPEG, PNG and WebP are the only common types that meet all three.

| Type                   | Status                   | Reason                                                                                                                                                                                                                                                                                           |
| ---------------------- | ------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| JPEG                   | Accepted                 | Universal; the default output of cameras, phones and most scanners                                                                                                                                                                                                                               |
| PNG                    | Accepted                 | Universal; lossless, suited to scans and line art                                                                                                                                                                                                                                                |
| WebP                   | Accepted                 | Supported by all current browsers; smaller than JPEG at similar quality                                                                                                                                                                                                                          |
| HEIC/HEIF              | Not accepted             | iPhone's default format. Most browsers outside Safari can't display it, and GD can't read it. iOS usually converts to JPEG when a photo is picked through a browser upload, which reduces the need. Supporting it means converting to JPEG/WebP on upload (Imagick can; it's available in Sail). |
| AVIF                   | Not accepted (candidate) | Current browsers support it and it compresses better than WebP. GD supports it in Sail, but production PHP may not. Add it once the production host's PHP is confirmed to support it.                                                                                                            |
| TIFF                   | Not accepted             | Common for archival scans, but browsers can't display it and the files are very large. Would need conversion on upload.                                                                                                                                                                          |
| GIF                    | Not accepted             | Limited to 256 colors, which is poor for photographs; animation isn't needed here.                                                                                                                                                                                                               |
| SVG                    | Not accepted             | Can contain scripts. Serving uploaded SVGs from the app's domain is a cross-site scripting (XSS) risk. Laravel's image rules exclude SVG by default for this reason.                                                                                                                             |
| BMP, RAW (CR2, NEF, …) | Not accepted             | Uncompressed or camera-specific; browsers can't display RAW, and neither format offers any benefit over JPEG here.                                                                                                                                                                               |

**To add a type:** add its extension to
`StoreArtPieceRequest::ACCEPTED_IMAGE_EXTENSIONS` (the dialog picks it up
through the `imageUploadLimits` prop). Optionally add a display label in
`extensionLabels` in `StoreArtPiece.vue`. A type browsers can't display
also displays through its WebP copies (see "Smaller copies"), but "open
full size" shows the original. Then add a test case for it.

## Limit source of truth

`StoreArtPieceRequest::MAX_IMAGES`, `MAX_IMAGE_KILOBYTES` and
`MAX_TOTAL_KILOBYTES` define the limits. The server rules use them
directly (the total via the reusable
[`MaxTotalFileSize`](../../app/Rules/MaxTotalFileSize.php) rule), and
`StoreArtPieceRequest::imageUploadLimits()` sends them to the client as
the `imageUploadLimits` dashboard prop (typed by `ImageUploadLimits` in
[types/art-pieces.ts](../../resources/js/types/art-pieces.ts)). Changing
a constant updates both sides. This includes the accepted file types
(`ACCEPTED_IMAGE_EXTENSIONS`, sent as `accepted_extensions`); the dialog
keeps only display labels for them. Closing the dialog keeps the
selected images as a draft but clears the notices.

## Environments

The application code is identical across environments. The
infrastructure in front of it, and therefore most limits, is not.

| Layer            | Local (Sail)                                                | Production (host TBD)                                                                        |
| ---------------- | ----------------------------------------------------------- | -------------------------------------------------------------------------------------------- |
| Web server       | `php artisan serve` (PHP built-in server; development only) | nginx + PHP-FPM, Octane, or a managed platform                                               |
| Concurrency      | 1 process                                                   | Worker pool                                                                                  |
| Upload buffering | None. The PHP process receives the body.                    | Web server/platform buffers the body before PHP                                              |
| Body size limits | PHP only                                                    | Load balancer, web server (nginx `client_max_body_size` default 1 MB), PHP. The lowest wins. |
| PHP config       | Sail defaults (`memory_limit` unlimited)                    | Host config (`memory_limit` default 128M)                                                    |
| Storage          | `public` disk → `storage/app/public/art-pieces`             | S3                                                                                           |
| Image delivery   | Web server via `public/storage` symlink                     | S3 or CDN                                                                                    |

All limits must be re-verified against the production host before
deployment.

## Architecture (local)

```mermaid
flowchart TB
    subgraph Browser
        D["Dashboard.vue"] --> C["StoreArtPiece.vue<br/>drop zone + useForm"]
        C --> W["Wayfinder action<br/>store.url → /art-pieces"]
        W --> I["Inertia client<br/>multipart/form-data"]
    end
    subgraph Server["Server (Sail)"]
        AS["php artisan serve"] --> PHP["PHP<br/>ini limits, temp files"]
        PHP --> MW["Middleware<br/>ValidatePostSize, session, CSRF, auth, verified"]
        MW --> FR["StoreArtPieceRequest"]
        FR --> CT["ArtPieceController@store"]
    end
    DISK[("public disk")]
    DB[("Postgres")]
    I -->|"POST"| AS
    CT -->|"1. store files"| DISK
    CT -->|"2. transaction"| DB
```

## Write path

| #   | Location                                                                                                                                            | Responsibility                                                                                                                                                                                                                                                                                                                                                                                                                               |
| --- | --------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 0   | [ArtPieceController.php:46](../../app/Http/Controllers/ArtPieceController.php#L46) → [Dashboard.vue:56](../../resources/js/pages/Dashboard.vue#L56) | Upload limits passed from `StoreArtPieceRequest` to the dialog as the `limits` prop.                                                                                                                                                                                                                                                                                                                                                         |
| 1   | [StoreArtPiece.vue:65](../../resources/js/components/StoreArtPiece.vue#L65)                                                                         | `useForm` state, with `images: File[]`.                                                                                                                                                                                                                                                                                                                                                                                                      |
| 2   | [StoreArtPiece.vue:153](../../resources/js/components/StoreArtPiece.vue#L153)                                                                       | `addFiles`: rejects files by extension, then per-image size (`max_image_bytes`), then count (`max_images`), then remaining total (`max_total_bytes`). Accepted files are appended to `form.images` with preview URLs, and rejection notices are collected. Called from `handleDrop` ([L204](../../resources/js/components/StoreArtPiece.vue#L204)) and the hidden file input ([L209](../../resources/js/components/StoreArtPiece.vue#L209)). |
| 3   | [StoreArtPiece.vue:259](../../resources/js/components/StoreArtPiece.vue#L259)                                                                       | `form.post(store.url())`. Inertia switches to `multipart/form-data` because the payload contains `File` objects. Progress is exposed as `form.progress`.                                                                                                                                                                                                                                                                                     |
| 4   | PHP                                                                                                                                                 | Enforces ini limits and writes the files to temp storage (`$_FILES`).                                                                                                                                                                                                                                                                                                                                                                        |
| 5   | Middleware                                                                                                                                          | `ValidatePostSize` (413 above `post_max_size`), the `web` group (session, CSRF), then `auth` and `verified`.                                                                                                                                                                                                                                                                                                                                 |
| 6   | [routes/web.php:51](../../routes/web.php#L51)                                                                                                       | `POST art-pieces` → `ArtPieceController@store`.                                                                                                                                                                                                                                                                                                                                                                                              |
| 7   | [StoreArtPieceRequest.php](../../app/Http/Requests/StoreArtPieceRequest.php)                                                                        | `images` max `MAX_IMAGES`, and [`MaxTotalFileSize`](../../app/Rules/MaxTotalFileSize.php) totals the file sizes against `MAX_TOTAL_KILOBYTES`; `images.*` must be `File::types(ACCEPTED_IMAGE_EXTENSIONS)->max(MAX_IMAGE_KILOBYTES)`. Type is detected from file contents. This is the authoritative check, since client checks can be bypassed.                                                                                             |
| 8   | [ArtPieceController.php:178](../../app/Http/Controllers/ArtPieceController.php#L178)                                                                | Inside the `try`: [strips each photo's metadata](../../app/Services/ArtPieceImageFiles.php#L201) (GPS, camera details; rotation applied to the pixels first, colour profile kept), then stores each file to `art-pieces/` on `ArtPieceImage::DISK`, recording each path. A `false` return (the disk has `throw => false`) is turned into an exception.                                                                                       |
| 9   | [ArtPieceController.php:181](../../app/Http/Controllers/ArtPieceController.php#L181)                                                                | Transaction: insert `art_pieces`, then one `art_piece_images` row per stored path, with its `position`.                                                                                                                                                                                                                                                                                                                                      |
| 10  | [ArtPieceController.php:200](../../app/Http/Controllers/ArtPieceController.php#L200)                                                                | On any failure (a file that fails to store, or the transaction): delete every file stored so far, then rethrow. No orphan files.                                                                                                                                                                                                                                                                                                             |
| 11  | [ArtPieceController.php:208](../../app/Http/Controllers/ArtPieceController.php#L208)                                                                | Flash a toast and redirect back.                                                                                                                                                                                                                                                                                                                                                                                                             |

## Read path

| #   | Location                                                                                                                                                 | Responsibility                                                                                                                                                                                                                                                             |
| --- | -------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1   | [ArtPieceController.php:32](../../app/Http/Controllers/ArtPieceController.php#L32)                                                                       | Paginated pieces with `images` eager-loaded in `position` order (2 queries).                                                                                                                                                                                               |
| 2   | [ArtPieceImage.php](../../app/Models/ArtPieceImage.php)                                                                                                  | The `url` accessor returns `Storage::disk(DISK)->url($path)`. Only paths are persisted, so changing disk doesn't require a data migration.                                                                                                                                 |
| 3   | [Dashboard.vue:84](../../resources/js/pages/Dashboard.vue#L84)                                                                                           | Renders `images[0]`.                                                                                                                                                                                                                                                       |
| 4   | [ArtPieceController.php:52](../../app/Http/Controllers/ArtPieceController.php#L52) → [art-pieces/Show.vue](../../resources/js/pages/art-pieces/Show.vue) | Each dashboard card links to `GET /art-pieces/{artPiece}` (`art-pieces.show`). The page shows all images in `position` order via [ArtPieceImageGallery.vue](../../resources/js/components/ArtPieceImageGallery.vue); the main image opens the full-size file in a new tab. |
| 4b  | [GalleryController.php](../../app/Http/Controllers/GalleryController.php)                                                                                | Public read path for non-draft pieces: `/` (first image as cover) and `/art/{artPiece}` (same image viewer). See [public-gallery.md](public-gallery.md).                                                                                                                   |
| 5   | Delivery                                                                                                                                                 | Local: web server via the `public/storage` symlink. Production: S3/CDN. Laravel doesn't serve the image bytes in either case.                                                                                                                                              |

## Editing photos after creation

The admin piece page has a **Photos** section under the gallery
([ArtPieceImageEditor.vue](../../resources/js/components/ArtPieceImageEditor.vue)):
**Add photos**, and per photo **↺ Left**, **Right ↻**, **Replace** and
**Remove**. Photo 1 is the cover.

| Method | Path                                                  | Name                        | Handler                                                                                        |
| ------ | ----------------------------------------------------- | --------------------------- | ---------------------------------------------------------------------------------------------- |
| POST   | `/admin/art-pieces/{artPiece}/images`                 | `art-pieces.images.store`   | [ArtPieceImageController::store](../../app/Http/Controllers/ArtPieceImageController.php#L35)   |
| POST   | `/admin/art-pieces/{artPiece}/images/{image}/replace` | `art-pieces.images.replace` | [ArtPieceImageController::replace](../../app/Http/Controllers/ArtPieceImageController.php#L68) |
| POST   | `/admin/art-pieces/{artPiece}/images/{image}/rotate`  | `art-pieces.images.rotate`  | [ArtPieceImageController::rotate](../../app/Http/Controllers/ArtPieceImageController.php#L80)  |
| DELETE | `/admin/art-pieces/{artPiece}/images/{image}`         | `art-pieces.images.destroy` | [ArtPieceImageController::destroy](../../app/Http/Controllers/ArtPieceImageController.php#L93) |

All are behind `auth` + `verified`. The `{image}` routes use scoped
bindings: an image id from another piece returns 404.

- **Add:** same per-file and per-request limits as creating a piece
  ([StoreArtPieceImagesRequest](../../app/Http/Requests/StoreArtPieceImagesRequest.php)),
  and the piece's total stays within `MAX_IMAGES` ("A piece can have at
  most 19 photos. This one has room for 1 more."). New photos go after
  the existing ones. Metadata is stripped as on creation.
- **Replace:** one file, same rules
  ([ReplaceArtPieceImageRequest](../../app/Http/Requests/ReplaceArtPieceImageRequest.php)).
  The photo keeps its place in the order. Uses `POST` because browsers
  can only send files with `POST`.
- **Rotate:** a quarter turn left or right
  ([RotateArtPieceImageRequest](../../app/Http/Requests/RotateArtPieceImageRequest.php)
  accepts only `degrees` 90 or -90). Imagick rotates the stored file;
  the photo keeps its place. Cropping and other edits are left to photo
  apps, before uploading.
- **Remove:** asks for confirmation, then deletes the row and the file.
  Positions may have gaps afterwards; order is still by `position`.

**New file for every change.** Replacing and rotating write a **new**
file name, point the row at it, then delete the old file
([ArtPieceImageController::swapFile](../../app/Http/Controllers/ArtPieceImageController.php#L106)).
The new URL means browsers never show a cached copy of the old photo.
If saving the row fails, the new file is deleted instead, so no file is
left that no row points at.

**One place for photo files.** [ArtPieceImageFiles](../../app/Services/ArtPieceImageFiles.php)
stores (with metadata stripping), rotates and deletes photo files.
Creating a piece, deleting a piece and the photo editor all use it.

## Data

| Table              | Columns written                                                                             |
| ------------------ | ------------------------------------------------------------------------------------------- |
| `art_pieces`       | `name`, `description`, `price_cents`, `status` (`draft`; changed later from the admin page) |
| `art_piece_images` | `art_piece_id`, `path` (disk-relative, e.g. `art-pieces/<hash>.jpg`), `position`            |

See [schema.md](schema.md).

## Limits (local)

From the Sail container, 2026-11-07:

| Limit                                  | Scope              | Value     | On breach                                   |
| -------------------------------------- | ------------------ | --------- | ------------------------------------------- |
| `post_max_size`                        | entire request     | 100M      | 413 (`PostTooLargeException`)               |
| `upload_max_filesize`                  | per file           | 100M      | file rejected                               |
| `max_file_uploads`                     | files per request  | 20        | excess files silently dropped               |
| `memory_limit`                         | per request        | unlimited | n/a                                         |
| Concurrency (`artisan serve`)          | server             | 1         | requests queue behind uploads               |
| `images` (`MAX_IMAGES`)                | files per form     | 19        | blocked when added; server validation error |
| `images.*` (`MAX_IMAGE_KILOBYTES`)     | per file           | 10 MB     | blocked when added; server validation error |
| `images` total (`MAX_TOTAL_KILOBYTES`) | all files together | 80 MB     | blocked when added; server validation error |

**Constraints:** all images share one request, so:

- `MAX_TOTAL_KILOBYTES` must stay below every body size limit on the
  path (80 MB < 100M `post_max_size` locally), with headroom for the
  text fields and multipart overhead.
- `MAX_IMAGES` must stay **below** `max_file_uploads` (20). PHP drops
  extra files without an error, so with a limit of 20, a 25-file request
  would be cut to 20 and pass. At 19, a request PHP has cut to 20 still
  fails validation.

The count is a cap set by PHP, not a product limit. The total-size
budget is what actually protects the request. Revisit both when the
production host is chosen.

**Transfer time:** about `(MB × 8) ÷ upload Mbps` seconds, plus protocol
overhead. A maximum 80 MB payload takes ~64 s at 10 Mbps upload. A
typical payload (3 × ~5 MB) takes ~12 s.

**Capacity:** reads don't touch the application server. Writes hold one
worker for the duration of the request. At the expected volume (one
admin, ~3 images per piece) uploads have no meaningful effect on
storefront traffic in production.

## Production storage options

### A. Proxy through the application (current design)

Browser → load balancer → web server → PHP → S3. To adopt, set
`ArtPieceImage::DISK = 's3'` and configure credentials.

| Pros                                        | Cons                                                         |
| ------------------------------------------- | ------------------------------------------------------------ |
| No code changes                             | Subject to every layer's body size limit and timeout         |
| Server-side validation of the actual file   | Double transfer (client → app → S3)                          |
| Atomic with the form submission; no orphans | Holds a worker for the whole upload                          |
| Testable with `Storage::fake()`             | Not viable on Lambda-based hosting (payload cap of a few MB) |

### B. Direct-to-S3 via presigned URLs

The client requests a presigned URL per file, PUTs the file to S3, then
submits the form with the object keys. The app verifies the objects
exist and persists the keys.

| Pros                                                         | Cons                                                                 |
| ------------------------------------------------------------ | -------------------------------------------------------------------- |
| File never transits the application tier                     | Presign endpoint, client upload flow, confirmation step              |
| Single transfer; S3 limits (5 GB single PUT, 5 TB multipart) | Validation limited to presign conditions plus post-upload inspection |
| Per-file progress and retry                                  | Orphaned objects from abandoned forms (lifecycle rule needed)        |
| Compatible with serverless hosting                           | Bucket CORS and IAM configuration; harder to test                    |

**Decision:** A, for now. B's benefits are about scale, which doesn't apply
at current volume. Revisit if the chosen host caps request bodies.

## Smaller copies (thumbnails)

Phone photos are about 24 megapixels and 1.5–5 MB. Showing them as-is
made the gallery download about 18 MB for seven pieces and stall while
phones decoded them, so every photo also gets four WebP copies:

| Copy        | Longest side | Used for                                                                  |
| ----------- | ------------ | ------------------------------------------------------------------------- |
| `small`     | 320 px       | Little squares: the piece page's thumbnail strip, the photo editor's list |
| `medium`    | 600 px       | Gallery cards on ordinary (1×) screens: laptops, tablets                  |
| `thumbnail` | 1200 px      | Gallery cards on sharp (2–3×) screens like iPhones; dashboard cards       |
| `large`     | 2000 px      | Piece page photo                                                          |

`small` was added after measuring: the piece page's 60-pixel strip was
downloading 1200-pixel copies, ~1.2 MB of images for a 15-photo piece;
with `small` it's ~240 KB (the page as a whole went 2.2 MB → 1.3 MB).

Gallery cards offer `medium` and `thumbnail` as a `srcset`, with a
`sizes` rule for how wide a card shows (`GalleryCard::IMAGE_SIZES`); the
browser picks. A 1280-wide laptop now downloads ~240 KB of card photos
where it downloaded ~770 KB; an iPhone still gets the 1200-pixel copies
its sharp screen needs. The page's preload hint carries the same
choices, so the browser never fetches a photo twice.

- Made right after the photo is stored, rotated or replaced
  ([ArtPieceImageFiles.php](../../app/Services/ArtPieceImageFiles.php)),
  at `art-pieces/sized/{name}-{size}.webp`; deleted with the photo. If
  making them fails, the upload fails and leaves no files.
- Synchronous, not queued: about 0.6 s per phone photo, because the
  JPEG decoder is asked to skip detail the copies don't need. Smaller
  photos are copied at their own size, never enlarged.
- The color profile is kept, so the art's colors match the original.
- The original stays for "open full size" (`original_url`).
- Pages get `url` (large), `small_url`, `thumbnail_url` and `original_url`
  (`ArtPieceImage::toDisplayArray()`). A photo without copies falls
  back to the original, so nothing breaks before the backfill runs.
- Backfill after changing `SIZES`: `php artisan app:make-photo-sizes`
  (missing only) or `--all`. The deploy script runs it, so a new size is
  made for existing photos on the next deploy.

## Tests

- [PhotoSizesTest.php](../../tests/Feature/PhotoSizesTest.php): the
  smaller copies are made on upload, served to the gallery and piece
  pages, rebuilt when missing, and removed with their photo.
- [ArtPieceStoreTest.php](../../tests/Feature/ArtPieceStoreTest.php): guest and unverified-user rejection; ordered storage and toast;
  file cleanup when the transaction fails and when a later file fails
  to store; 19 images within 80 MB accepted; a phone-style JPEG with
  GPS and a rotation tag is stored without GPS or the tag, rotated
  upright; validation (non-file,
  disallowed type, SVG, oversize file, more than 19 files); the
  total-size error message.
- [DashboardTest.php](../../tests/Feature/DashboardTest.php): image URLs returned in `position` order; `imageUploadLimits` prop.
- [ArtPieceImageEditTest.php](../../tests/Feature/ArtPieceImageEditTest.php):
  guests blocked from all four actions; added photos go after existing
  ones (first photo at position 0); the per-piece photo limit; file
  validation; replace keeps the position, stores the new file and
  deletes the old one; a failed save deletes the new file and keeps the
  old; rotating right turns the photo clockwise (checked by where a
  marked corner ends up) into a new file and deletes the old one;
  rotating left turns it counterclockwise; anything other than 90 or -90
  is rejected; remove
  deletes only that photo; images from another piece return 404; the
  piece page gets the upload limits.
- Client-side checks in `StoreArtPiece.vue` have no automated tests (no
  JS test runner is installed).

## Open items

1. **Admin authorization.** Resolved for now by closing registration:
   only owner-created accounts exist, and all of them may upload. Add a
   role or gate if accounts with fewer permissions are ever needed.
2. **Thumbnails.** Done: see "Smaller copies (thumbnails)".
3. **Deletion.** Done: deleting a piece removes its image rows by
   cascade, then deletes the files explicitly
   ([ArtPieceController::destroy](../../app/Http/Controllers/ArtPieceController.php#L147)).
4. **Production storage.** Option A (through the app, onto the EC2
   server's disk) is live. Moving to S3 is a disk change
   (`ArtPieceImage::DISK`) plus copying the existing files; until then,
   backups are the only off-server copy, and they aren't set up yet
   ([deploy.md](deploy.md#still-to-do)).
5. **Adding images to an existing piece.** Done: see
   [Editing photos after creation](#editing-photos-after-creation).
   Reordering photos (choosing a different cover) isn't built yet.
6. **Strip location metadata.** Done on upload (see Behavior). Images
   uploaded before this change still carry GPS data; production starts
   with an empty database, so none of them are public.
7. **Cap image dimensions.** File size doesn't bound decoded size: a
   5 MB PNG can be 30,000 × 30,000 pixels, which takes gigabytes of
   memory to decode. Add `File::image()->dimensions(...)` limits before
   any server-side image processing (thumbnails, metadata stripping)
   ships.
