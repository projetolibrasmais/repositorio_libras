<?php

namespace App\Http\Requests;

use App\Rules\UniqueSlug;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSinalRequest extends FormRequest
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
            'palavra_portugues' => ['required', 'string', 'max:255', 'unique:sinais,palavra_portugues', new UniqueSlug('sinais')],
            'definicao' => 'required|string',
            'config_mao' => 'required|string',
            'ponto_articulacao' => 'required|string',
            'orientacao_palma_mao' => 'required|string',
            'movimento' => 'required|string',
            'expressao_nao_manual' => 'required|string',
            'contexto_utilizacao' => 'required|string',
            'status' => 'required|in:catalogado,em_validacao,publicado',
            'video' => 'required|file|mimes:mp4,avi,mov,wmv|max:51200', // Max 50MB
            'imagens' => 'array|max:19',
            'imagens.*' => 'file|mimes:jpg,jpeg,png,gif,webp|max:5120', // Max 5MB each
            'categorias' => 'required|array|min:1',
            'categorias.*' => ['required', 'integer', 'distinct', Rule::exists('categorias', 'id')->whereNull('deleted_at')],
        ];
    }

    /**
     * Custom messages for validation errors.
     */
    public function messages(): array
    {
        return [
            'unique' => 'A palavra em português já foi registrada.',
            'required' => 'O campo :attribute é obrigatório.',
            'string' => 'O campo :attribute deve ser uma string.',
            'video.max' => 'O vídeo deve ter no máximo 50 MB.',
            'imagens.max' => 'Envie no máximo 19 imagens por vez.',
            'imagens.*.max' => 'Cada imagem deve ter no máximo 5 MB.',
            'max' => 'O campo :attribute não pode exceder :max caracteres.',
            'in' => 'O campo :attribute deve ser um dos seguintes valores: :values.',
            'file' => 'O campo :attribute deve ser um arquivo válido.',
            'mimes' => 'O campo :attribute deve ser um arquivo do tipo: :values.',
            'array' => 'O campo :attribute deve ser um array.',
            'exists' => 'O valor selecionado para :attribute é inválido.',
        ];
    }

    /**
     * Get custom attributes for validator errors.
     */
    public function attributes(): array
    {
        return [
            'palavra_portugues' => 'palavra em português',
            'definicao' => 'definição',
            'config_mao' => 'configuração da mão',
            'ponto_articulacao' => 'ponto de articulação',
            'orientacao_palma_mao' => 'orientação da palma da mão',
            'movimento' => 'movimento',
            'expressao_nao_manual' => 'expressão não manual',
            'contexto_utilizacao' => 'contexto de utilização',
            'status' => 'status',
            'video' => 'vídeo',
            'desenho' => 'desenho',
            'categorias' => 'categorias',
            'imagens' => 'imagens',
        ];
    }
}
