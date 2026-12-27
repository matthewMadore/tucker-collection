<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\SitePageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Page text the admins edit from the admin pages (today just the About
 * page), so changing it needs no deploy.
 *
 * @property string $key
 * @property string $heading
 * @property string $body paragraphs separated by a blank line
 * @property string $caption
 * @property ?CarbonImmutable $updated_at
 */
final class SitePage extends Model
{
    /** @use HasFactory<SitePageFactory> */
    use HasFactory;

    public const string ABOUT = 'about';

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = ['key', 'heading', 'body', 'caption'];

    /**
     * The About page (its starting text comes from the migration).
     */
    public static function about(): self
    {
        return self::query()->findOrFail(self::ABOUT);
    }

    /**
     * The body as paragraphs: split on blank lines, single line breaks kept
     * inside a paragraph, empty ones dropped.
     *
     * @return list<string>
     */
    public function paragraphs(): array
    {
        $paragraphs = preg_split('/\R\s*\R/', trim(str_replace("\r\n", "\n", $this->body)));

        return array_values(array_filter(array_map(trim(...), $paragraphs === false ? [] : $paragraphs), filled(...)));
    }
}
