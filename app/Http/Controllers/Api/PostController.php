<?php

namespace App\Http\Controllers\Api;

use App\Support\SeoFields;
use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Services\ImageUploader;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use App\Traits\ApiResponse;

class PostController extends Controller
{
    use ApiResponse;

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $limit = $request->get('limit', 10);
        $posts = Post::latest()->paginate($limit);

        return $this->successResponse([
            'posts' => $posts->items(),
            'pagination' => [
                'current_page' => $posts->currentPage(),
                'per_page'     => $posts->perPage(),
                'total_items'  => $posts->total(),
                'total_pages'  => $posts->lastPage(),
                'has_next'     => $posts->hasMorePages(),
                'has_prev'     => $posts->currentPage() > 1,
            ],
        ], __('api.posts_fetched'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request, ImageUploader $images)
    {
        $validated = $request->validate([
            ...SeoFields::RULES,
            'title_ar' => 'required|string|max:255',
            'title_en' => 'required|string|max:255',
            'description_ar' => 'required|string',
            'description_en' => 'required|string',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:10240',
        ]);

        if ($request->hasFile('image')) {
            $validated['image'] = $images->store($request->file('image'), 'posts');
        }

        $post = Post::create($validated);

        return $this->successResponse($post, __('api.post_created'), 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(Post $post)
    {
        return $this->successResponse($post, __('api.post_fetched'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Post $post, ImageUploader $images)
    {
        $validated = $request->validate([
            ...SeoFields::RULES,
            'title_ar' => 'sometimes|required|string|max:255',
            'title_en' => 'sometimes|required|string|max:255',
            'description_ar' => 'sometimes|required|string',
            'description_en' => 'sometimes|required|string',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:10240',
        ]);

        if ($request->hasFile('image')) {
            // Delete old image
            if ($post->image) {
                Storage::disk('public')->delete($post->image);
            }
            $validated['image'] = $images->store($request->file('image'), 'posts');
        }

        $post->update($validated);

        return $this->successResponse($post, __('api.post_updated'));
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Post $post)
    {
        // Soft delete: the image stays with the row
        $post->delete();

        return $this->successResponse(null, __('api.post_deleted'));
    }
}
