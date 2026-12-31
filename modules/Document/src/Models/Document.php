<?php

declare(strict_types=1);

namespace AcMarche\Document\Models;

use AcMarche\Document\Database\Factories\DocumentFactory;
use AcMarche\Document\Observers\DocumentObserver;
use AcMarche\Security\Models\HasUserAdd;
use Illuminate\Database\Eloquent\Attributes\Connection;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Laravel\Scout\Searchable;

#[ObservedBy([DocumentObserver::class])]
#[Connection('maria-document')]
#[Fillable([
    'name',
    'content',
    'file_path',
    'file_name',
    'file_size',
    'file_mime',
    'user_add',
    'category_id',
])]
final class Document extends Model
{
    use HasFactory;
    use HasUserAdd;
    use Searchable;
    use SoftDeletes;

    /**
     * @return BelongsTo<Category>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * Get the indexable data array for the model.
     *
     * @return array<string, mixed>
     */
    public function toSearchableArray(): array
    {
        return [
            'id' => (int) $this->id,
            'name' => $this->name,
            'content' => strip_tags((string) $this->content),
            'file_name' => $this->file_name,
        ];
    }

    /**
     * Get the name of the index associated with the model.
     */
    public function searchableAs(): string
    {
        return 'documents_index';
    }

    /**
     * Disk-relative path to the stored file, resolved from the file name.
     *
     * Historical records only store the bare file name, while files live in
     * the configured storage directory (e.g. "documents/foo.pdf").
     */
    public function filePathOnDisk(): ?string
    {
        if (blank($this->file_name)) {
            return null;
        }

        if (str_contains((string) $this->file_name, '/')) {
            return $this->file_name;
        }

        return config('document.storage.directory').'/'.$this->file_name;
    }

    protected static function booted(): void
    {
        self::bootHasUser();
    }

    protected static function newFactory(): DocumentFactory
    {
        return DocumentFactory::new();
    }

    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
        ];
    }
}
