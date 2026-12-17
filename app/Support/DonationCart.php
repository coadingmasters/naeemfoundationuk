<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Session-backed donation basket.
 *
 * Each line item: ['id', 'cause', 'amount', 'qty', 'frequency', 'image']
 */
class DonationCart
{
    public const SESSION_KEY = 'donation_cart';

    /** Payment provider fee applied to the subtotal (1.4%). */
    public const FEE_RATE = 0.014;

    /** @return array<int, array<string, mixed>> */
    public static function items(): array
    {
        return array_values(session(self::SESSION_KEY, []));
    }

    public static function add(array $item): void
    {
        $items = session(self::SESSION_KEY, []);

        // Merge duplicates (same cause + amount + frequency) by bumping the quantity.
        foreach ($items as $key => $existing) {
            if (
                $existing['cause'] === $item['cause']
                && ($existing['campaign'] ?? null) === ($item['campaign'] ?? null)
                && ($existing['schedule'] ?? null) === ($item['schedule'] ?? null)
                && (float) $existing['amount'] === (float) $item['amount']
                && ($existing['frequency'] ?? 'one-off') === ($item['frequency'] ?? 'one-off')
            ) {
                $items[$key]['qty'] = (int) $existing['qty'] + (int) ($item['qty'] ?? 1);
                session([self::SESSION_KEY => $items]);

                return;
            }
        }

        $item['id'] = (string) Str::uuid();
        $item['qty'] = (int) ($item['qty'] ?? 1);
        $items[] = $item;

        session([self::SESSION_KEY => $items]);
    }

    /** Maximum quantity allowed per basket line. */
    public const MAX_QTY = 99;

    /** Set a line's quantity. A quantity below 1 removes the line entirely. */
    public static function setQty(string $id, int $qty): void
    {
        $items = session(self::SESSION_KEY, []);

        foreach ($items as $key => $item) {
            if (($item['id'] ?? null) !== $id) {
                continue;
            }

            if ($qty < 1) {
                unset($items[$key]);
            } else {
                $items[$key]['qty'] = min($qty, self::MAX_QTY);
            }

            break;
        }

        session([self::SESSION_KEY => array_values($items)]);
    }

    public static function remove(string $id): void
    {
        $items = array_filter(
            session(self::SESSION_KEY, []),
            fn ($item) => ($item['id'] ?? null) !== $id
        );

        session([self::SESSION_KEY => array_values($items)]);
    }

    public static function clear(): void
    {
        session()->forget(self::SESSION_KEY);
    }

    public static function count(): int
    {
        return array_sum(array_map(fn ($i) => (int) $i['qty'], self::items()));
    }

    public static function subtotal(): float
    {
        return round(
            array_sum(array_map(fn ($i) => (float) $i['amount'] * (int) $i['qty'], self::items())),
            2
        );
    }

    public static function fee(): float
    {
        return round(self::subtotal() * self::FEE_RATE, 2);
    }

    /** Total including the transaction fee only when the donor opts to cover it. */
    public static function total(bool $coverFee = false): float
    {
        return round(self::subtotal() + ($coverFee ? self::fee() : 0), 2);
    }

    public static function isEmpty(): bool
    {
        return self::items() === [];
    }

    /** The recurring frequency of the basket: 'daily', 'weekly', 'monthly', 'yearly', or 'one-off'. */
    public static function frequency(): string
    {
        foreach (self::items() as $item) {
            $f = $item['frequency'] ?? 'one-off';
            if (in_array($f, ['daily', 'weekly', 'monthly', 'yearly'], true)) {
                return $f;
            }
        }

        return 'one-off';
    }

    /**
     * Every distinct recurring frequency in the basket. PayPal can run only one
     * schedule per subscription, so more than one can't be paid together.
     *
     * @return array<int, string>
     */
    public static function recurringFrequencies(): array
    {
        return array_values(array_unique(array_filter(
            array_map(fn ($i) => $i['frequency'] ?? 'one-off', self::items()),
            fn ($f) => $f !== 'one-off',
        )));
    }

    /** Sum of the recurring lines only (what repeats every period). */
    public static function recurringSubtotal(): float
    {
        return round(array_sum(array_map(
            fn ($i) => ($i['frequency'] ?? 'one-off') !== 'one-off' ? (float) $i['amount'] * (int) $i['qty'] : 0,
            self::items(),
        )), 2);
    }

    /**
     * The amount PayPal takes every period: the recurring lines (+ their share
     * of the fee when the donor covers it). One-off lines in the same basket are
     * charged once, as the subscription's setup fee — never repeated.
     */
    public static function recurringAmount(bool $coverFee = false): float
    {
        $recurring = self::recurringSubtotal();

        return round($recurring + ($coverFee ? round($recurring * self::FEE_RATE, 2) : 0), 2);
    }

    /** What's charged once on day one: the one-off lines (+ their fee share). */
    public static function oneOffAmount(bool $coverFee = false): float
    {
        return max(0, round(self::total($coverFee) - self::recurringAmount($coverFee), 2));
    }

    /** Is this a recurring (daily, weekly, monthly or yearly) gift? */
    public static function isRecurring(): bool
    {
        return self::frequency() !== 'one-off';
    }

    /** The PayPal interval unit for the basket, or null for a one-off. */
    public static function intervalUnit(): ?string
    {
        return self::intervalUnitFor(self::frequency());
    }

    /** The PayPal interval unit for one frequency, or null for a one-off. */
    public static function intervalUnitFor(string $frequency): ?string
    {
        return match ($frequency) {
            'daily' => 'DAY',
            'weekly' => 'WEEK',
            'monthly' => 'MONTH',
            'yearly' => 'YEAR',
            default => null,
        };
    }

    /**
     * The basket's recurring lines, in basket order.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function recurringLines(): array
    {
        return array_values(array_filter(
            self::items(),
            fn ($i) => ($i['frequency'] ?? 'one-off') !== 'one-off',
        ));
    }

    /**
     * Two or more recurring lines: each is set up as its OWN PayPal subscription, so
     * every gift keeps its own schedule and can be cancelled on its own.
     */
    public static function splitRecurring(): bool
    {
        return count(self::recurringLines()) >= 2;
    }

    /**
     * The recurring line the donor sets up next: the first one without a subscription
     * yet. Gifts are set up one at a time, in basket order, so the basket's one-off part
     * is charged exactly once (with the first subscription).
     *
     * @return array<string, mixed>|null
     */
    public static function nextSplitLine(): ?array
    {
        $done = (array) session('donation.subscribed_lines', []);

        foreach (self::recurringLines() as $line) {
            if (! isset($done[$line['id']])) {
                return $line;
            }
        }

        return null;
    }

    /** One line's total (amount x quantity). */
    public static function lineSubtotal(array $item): float
    {
        return round((float) ($item['amount'] ?? 0) * (int) ($item['qty'] ?? 1), 2);
    }

    /** What one recurring line is charged each period (+ its fee share when the donor covers it). */
    public static function lineRecurringAmount(array $item, bool $coverFee = false): float
    {
        $line = self::lineSubtotal($item);

        return round($line + ($coverFee ? round($line * self::FEE_RATE, 2) : 0), 2);
    }
}
