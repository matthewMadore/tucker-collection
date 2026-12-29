<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Concerns\ArtPieceValidationRules;
use App\Concerns\ReadsUploadedImages;
use App\Rules\MaxTotalFileSize;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;

final class StoreArtPieceRequest extends FormRequest
{
    use ArtPieceValidationRules, ReadsUploadedImages;

    /**
     * Shared with the upload dialog (via the dashboard props) so the
     * client-side checks always match these rules.
     *
     * All images go up in one request, so:
     * - MAX_IMAGES must stay below PHP's max_file_uploads (20). PHP silently drops
     *   files past that limit, so with MAX_IMAGES = 20 an oversized request would be
     *   truncated to 20 and pass validation. At 19, a truncated request still fails.
     * - MAX_TOTAL_KILOBYTES must stay below PHP's post_max_size (100M).
     * See docs/project/image-upload.md.
     */
    public const int MAX_IMAGES = 19;

    public const int MAX_IMAGE_KILOBYTES = 10 * 1024;

    public const int MAX_TOTAL_KILOBYTES = 80 * 1024;

    /**
     * Accepted image file extensions. The server checks the type detected from
     * the file's contents; the dialog checks the file name's extension.
     *
     * @var list<string>
     */
    public const array ACCEPTED_IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

    /**
     * Get the validation rules that apply to the request.
     *
     * Price arrives in dollars (e.g. "49.99"); the controller converts it to cents.
     * Images arrive as uploaded files, in display order. rotations[i] is how
     * far to turn images[i] clockwise before saving (set in the upload
     * dialog's preview); missing means no turn.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...$this->artPieceDetailRules(),
            'images' => ['nullable', 'array', 'max:'.self::MAX_IMAGES, new MaxTotalFileSize(self::MAX_TOTAL_KILOBYTES)],
            'images.*' => [
                'required',
                File::types(self::ACCEPTED_IMAGE_EXTENSIONS)->max(self::MAX_IMAGE_KILOBYTES),
            ],
            'rotations' => ['nullable', 'array', 'max:'.self::MAX_IMAGES],
            'rotations.*' => ['integer', Rule::in([0, 90, 180, 270])],
        ];
    }

    /**
     * Each photo by its place in the list ("The photo 2 field must be a file
     * of type…"), not its array key ("images.1").
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['images.*' => __('photo :position')];
    }

    /**
     * The upload limits in the shape the upload dialog expects.
     *
     * @return array{max_images: int, max_image_bytes: int, max_total_bytes: int, accepted_extensions: list<string>}
     */
    public static function imageUploadLimits(): array
    {
        return [
            'max_images' => self::MAX_IMAGES,
            'max_image_bytes' => self::MAX_IMAGE_KILOBYTES * 1024,
            'max_total_bytes' => self::MAX_TOTAL_KILOBYTES * 1024,
            'accepted_extensions' => self::ACCEPTED_IMAGE_EXTENSIONS,
        ];
    }
}
