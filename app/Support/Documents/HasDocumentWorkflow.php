<?php

namespace App\Support\Documents;

use App\Models\User;
use App\Modules\Core\Services\ApprovalNotices;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Lifecycle columns and locking for document models.
 *
 * Expected columns: number (unique), status, approved_by, approved_at,
 * posted_by, posted_at, cancelled_by, cancelled_at, cancel_reason.
 * Add them with the Blueprint macro: $table->documentWorkflow();
 *
 * Once a document leaves Draft it is locked: only the workflow columns and
 * the ones listed in $mutableWhenLocked may change, and it cannot be deleted.
 *
 * @property string $number
 * @property string $status
 * @property Carbon|null $approved_at
 * @property Carbon|null $posted_at
 * @property Carbon|null $cancelled_at
 * @property string|null $cancel_reason
 */
trait HasDocumentWorkflow
{
    /**
     * Columns the workflow itself writes after a document is locked.
     *
     * @var list<string>
     */
    private static array $workflowColumns = [
        'status', 'approved_by', 'approved_at', 'posted_by', 'posted_at',
        'cancelled_by', 'cancelled_at', 'cancel_reason', 'updated_at',
    ];

    public static function bootHasDocumentWorkflow(): void
    {
        // The creator is recorded on every document: they may not approve it.
        static::creating(function (self $document) {
            if ($document->getAttribute('created_by') === null && auth()->id() !== null) {
                $document->setAttribute('created_by', auth()->id());
            }
            // New documents start as drafts (the database default), known to the model right away.
            if ($document->getAttribute('status') === null) {
                $document->setAttribute('status', DocumentStatus::DRAFT);
            }
        });

        // Y3: the users who can approve a new draft are told it is waiting.
        static::created(function (self $document) {
            if (auth()->id() !== null && app(Approvals::class)->required($document->documentType())) {
                app(ApprovalNotices::class)->notify($document);
            }
        });

        static::updating(function (self $document) {
            // The number is assigned once, on the server, when the document is created; it never changes.
            if ($document->isDirty('number') && $document->getOriginal('number') !== null) {
                throw new DocumentException("{$document->getOriginal('number')}: a document number cannot be changed.");
            }
            if ($document->getOriginal('status') === DocumentStatus::DRAFT || $document->getOriginal('status') === null) {
                return;
            }
            // X3: an approved document whose amount went up beyond what was approved goes back for approval.
            if ($document instanceof HasApprovalAmount && $document->getOriginal('status') === DocumentStatus::APPROVED
                && $document->getAttribute('status') === DocumentStatus::APPROVED && $document->getAttribute('posted_at') === null
                && app(ApprovalLimits::class)->needsReapproval($document)) {
                $document->setAttribute('status', DocumentStatus::DRAFT);
                $document->setAttribute('approved_by', null);
                $document->setAttribute('approved_at', null);
                app(ApprovalLimits::class)->void($document, 'Amount increased after approval');
                activity('documents')->performedOn($document)->event('returned for approval')->log('Amount increased after approval: returned for approval');
            }

            $allowed = array_merge(self::$workflowColumns, $document->mutableWhenLocked());
            $changed = array_diff(array_keys($document->getDirty()), $allowed);

            if ($changed !== []) {
                throw new DocumentException(
                    "{$document->number} is ".str_replace('_', ' ', (string) $document->getOriginal('status')).' and cannot be edited.'
                );
            }
        });

        static::deleting(function (self $document) {
            if ($document->status !== DocumentStatus::DRAFT) {
                throw new DocumentException("{$document->number} is not a draft and cannot be deleted. Cancel or reverse it instead.");
            }
        });
    }

    /**
     * Extra columns that may change after the document is locked, such as
     * progress quantities maintained by later documents.
     *
     * @return list<string>
     */
    public function mutableWhenLocked(): array
    {
        return [];
    }

    public function isDraft(): bool
    {
        return $this->status === DocumentStatus::DRAFT;
    }

    public function isApproved(): bool
    {
        return $this->status === DocumentStatus::APPROVED;
    }

    public function isPosted(): bool
    {
        return $this->posted_at !== null;
    }

    public function isCancelled(): bool
    {
        return $this->status === DocumentStatus::CANCELLED;
    }

    public function isEditable(): bool
    {
        return $this->isDraft();
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** @return BelongsTo<User, $this> */
    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    /** @return BelongsTo<User, $this> */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }
}
