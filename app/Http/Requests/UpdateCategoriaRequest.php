<?php

namespace App\Http\Requests;

use App\Rules\UniqueSlug;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCategoriaRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'nome' => [
                'required',
                'string',
                'max:50',
                'min:3',
                Rule::unique('categorias')->ignore($this->categoria->id),
                new UniqueSlug('categorias', $this->categoria->id),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'nome.required' => 'O nome da categoria é obrigatório.',
            'nome.max' => 'O nome da categoria pode ter no máximo :max caracteres.',
            'nome.unique' => 'O nome da categoria já esta sendo utilizado.',
            'nome.min' => 'O nome da categoria deve ter no mínimo :min caracteres.',
        ];
    }
}
