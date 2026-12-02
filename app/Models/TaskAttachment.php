<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskAttachment extends BaseModel
{
    protected $fillable = [
        'task_id',
        'task_comment_id',
        'uploaded_by',
        'path',
        'original_name',
        'mime_type',
        'size',
    ];

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function comment(): BelongsTo
    {
        return $this->belongsTo(TaskComment::class, 'task_comment_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function getIsPreviewableAttribute(): bool
    {
        return str_starts_with((string) $this->mime_type, 'image/')
            || in_array($this->mime_type, ['application/pdf', 'text/plain', 'text/csv'], true);
    }

    public function getSizeLabelAttribute(): string
    {
        $size = (int) $this->size;
        if ($size < 1024) return $size . ' B';
        if ($size < 1048576) return number_format($size / 1024, 1, ',', '.') . ' KB';
        return number_format($size / 1048576, 1, ',', '.') . ' MB';
    }
}
