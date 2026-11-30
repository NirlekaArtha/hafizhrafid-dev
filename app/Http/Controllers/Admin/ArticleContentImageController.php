<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Blog\Actions\UploadArticleContentImage;
use App\Domain\Blog\Models\Article;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UploadArticleContentImageRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;

class ArticleContentImageController extends Controller
{
    public function __invoke(
        UploadArticleContentImageRequest $request,
        UploadArticleContentImage $uploadImage,
        ?Article $article = null,
    ): JsonResponse {
        /** @var UploadedFile $file */
        $file = $request->file('upload');

        /** @var User $actor */
        $actor = $request->user();

        $url = $uploadImage->execute($file, $actor, $article);

        return response()->json([
            'url' => $url,
        ], 201);
    }
}
