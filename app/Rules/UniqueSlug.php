<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class UniqueSlug implements ValidationRule
{
    public function __construct(private string $table, private ?int $ignoreId = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }
        $slug = Str::slug($value);
        if ($slug === '') {
            $fail('Informe um nome com letras ou números.');

            return;
        }
        if (DB::table($this->table)->where('slug', $slug)
            ->when($this->ignoreId !== null, fn ($query) => $query->where('id', '!=', $this->ignoreId))->exists()) {
            $fail('Este nome gera um endereço já utilizado por outro registro, inclusive na lixeira.');
        }
    }
}
