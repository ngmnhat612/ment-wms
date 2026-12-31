<?php

namespace App\Services\Concerns;

use App\Services\Concurrency\SequenceGenerator;
use Illuminate\Support\Facades\DB;

class CodeGeneratorService
{
    public function __construct(
        private readonly ?SequenceGenerator $sequenceGenerator = null,
    ) {}

    private function sequences(): SequenceGenerator
    {
        return $this->sequenceGenerator ?? app(SequenceGenerator::class);
    }

    public function generateCode(
        string $table,
        string $column,
        string $prefix,
        int $digits = 4,
    ): string {
        $maxAllowed = (int) str_repeat('9', $digits);

        $next = $this->sequences()->next(
            "code:{$table}:{$column}:{$prefix}:{$digits}",
            function () use ($table, $column, $prefix, $digits): int {
                $maxSeq = DB::table($table)
                    ->where($column, 'like', $prefix.'%')
                    ->pluck($column)
                    ->map(fn ($code) => $this->extractSequence((string) $code, $prefix, $digits))
                    ->filter(fn ($n) => $n !== null)
                    ->max();

                return (int) ($maxSeq ?? 0);
            }
        );

        if ($next > $maxAllowed) {
            throw new \RuntimeException(
                "Prefix \"{$prefix}\" đã đạt giới hạn {$maxAllowed} mã."
            );
        }

        return $prefix.str_pad((string) $next, $digits, '0', STR_PAD_LEFT);
    }

    private function extractSequence(string $code, string $prefix, int $digits): ?int
    {
        $expectedLen = strlen($prefix) + $digits;

        if (strlen($code) !== $expectedLen) {
            return null;
        }

        $suffix = substr($code, strlen($prefix));

        if (! ctype_digit($suffix)) {
            return null;
        }

        return (int) $suffix;
    }

    public function generateVariantCode(string $parentCode): string
    {
        $next = $this->sequences()->next(
            "variant:{$parentCode}",
            function () use ($parentCode): int {
                $maxSuffix = DB::table('products')
                    ->where('code', 'like', $parentCode.'.%')
                    ->pluck('code')
                    ->map(function ($code) use ($parentCode) {
                        $suffix = substr((string) $code, strlen($parentCode) + 1);

                        return ctype_digit($suffix) ? (int) $suffix : null;
                    })
                    ->filter(fn ($n) => $n !== null)
                    ->max();

                return (int) ($maxSuffix ?? 0);
            }
        );

        return $parentCode.'.'.$next;
    }

    public function generateLotCode(int $productId, string $prefix = 'LO', array $excludeLotIds = []): array
    {
        $nextNumber = $this->sequences()->next(
            "lot:{$productId}",
            fn (): int => (int) (
                DB::table('lots')
                    ->where('product_id', $productId)
                    ->when(! empty($excludeLotIds), fn ($q) => $q->whereNotIn('id', $excludeLotIds))
                    ->max('lot_number') ?? 0
            )
        );

        return [
            'code' => $prefix.$nextNumber,
            'number' => $nextNumber,
        ];
    }
}
