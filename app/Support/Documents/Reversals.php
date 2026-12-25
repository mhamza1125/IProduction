<?php

namespace App\Support\Documents;

use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Reversing a posted document (registry, filled by modules): its journals get a mirror entry
 * dated in an open period, what it settled is re-opened, and the document shows Reversed.
 * Never an edit or a delete. Each module registers a handler that undoes the document's
 * effects or refuses with a plain reason when that is not safe:
 *
 *   Reversals::register(Payment::class, fn (Payment $p, CarbonInterface $date, string $why) => ...);
 *
 * Needs "{resource}.reverse" and a reason; the period lock applies through JournalPoster.
 */
final class Reversals
{
    /** @var array<class-string, Closure> handlers receive the locked document, the date and the narration */
    private static array $handlers = [];

    /**
     * @param  class-string  $class
     */
    public static function register(string $class, Closure $handler): void
    {
        self::$handlers[$class] = $handler;
    }

    public function supports(Model $document): bool
    {
        return isset(self::$handlers[$document::class]);
    }

    public function canReverse(Model&Document $document): bool
    {
        return $this->supports($document) && $document->getAttribute('posted_at') !== null && $document->getAttribute('status') !== 'reversed';
    }

    public function reverse(Model&Document $document, CarbonInterface $date, string $reason): Model&Document
    {
        if (trim($reason) === '') {
            throw new DocumentException('Give a reason for the reversal.');
        }
        $handler = self::$handlers[$document::class] ?? throw new DocumentException("{$document->getAttribute('number')} cannot be reversed here.");
        if (! auth()->user()?->can($document->permissionKey().'.reverse')) {
            throw new DocumentException('You do not have permission to reverse this document.');
        }

        return DB::transaction(function () use ($document, $date, $reason, $handler) {
            /** @var Model&Document $locked */
            $locked = $document->newQuery()->lockForUpdate()->findOrFail($document->getKey());
            $number = $locked->getAttribute('number');
            if ($locked->getAttribute('posted_at') === null) {
                throw new DocumentException("{$number} is not posted; cancel the draft instead.");
            }
            if ($locked->getAttribute('status') === 'reversed') {
                throw new DocumentException("{$number} is already reversed.");
            }
            if ($date->lessThan($locked->documentDate()->copy()->startOfDay())) {
                throw new DocumentException("The reversal cannot be dated before {$number} itself.");
            }

            $why = "Reversal of {$number}: {$reason}";
            $handler($locked, $date, $why);

            $locked->forceFill(['status' => 'reversed', 'cancelled_at' => now(), 'cancelled_by' => auth()->id(), 'cancel_reason' => mb_substr($why, 0, 255)])->save();
            activity('documents')->performedOn($locked)->event('reversed')->withProperties(['reason' => $reason, 'date' => $date->format('Y-m-d')])->log('Reversed');

            return $locked;
        });
    }
}
