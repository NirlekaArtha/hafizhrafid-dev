<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Domain\Blog\Models\Article;
use App\Models\User;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class UploadArticleContentImageRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if (! $user instanceof User || ! $user->isAdmin()) {
            return false;
        }

        $article = $this->route('article');

        if ($article instanceof Article) {
            return $user->can('update', $article);
        }

        return $user->can('create', Article::class);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'upload' => [
                'required',
                'file',
                'mimetypes:image/jpeg,image/png,image/webp,image/gif',
                'mimes:jpg,jpeg,png,webp,gif',
                'max:5120',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'upload.required' => __('admin.articles.upload.required'),
            'upload.file' => __('admin.articles.upload.invalid_type'),
            'upload.mimetypes' => __('admin.articles.upload.invalid_type'),
            'upload.mimes' => __('admin.articles.upload.invalid_type'),
            'upload.max' => __('admin.articles.upload.max_size'),
        ];
    }

    protected function failedValidation(Validator $validator): never
    {
        $message = $validator->errors()->first('upload') ?: __('admin.articles.upload.failed');

        throw new HttpResponseException(
            response()->json([
                'error' => [
                    'message' => $message,
                ],
            ], 422),
        );
    }

    protected function failedAuthorization(): never
    {
        throw new HttpResponseException(
            response()->json([
                'error' => [
                    'message' => __('admin.articles.upload.unauthorized'),
                ],
            ], 403),
        );
    }
}
