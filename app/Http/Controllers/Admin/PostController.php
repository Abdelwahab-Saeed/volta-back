<?php

namespace App\Http\Controllers\Admin;

use App\Support\SeoFields;
use App\Http\Controllers\Admin\Concerns\ManagesUploads;
use App\Http\Controllers\Controller;
use App\Models\Post;
use Illuminate\Http\Request;

class PostController extends Controller
{
    use ManagesUploads;

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $posts = Post::latest()->paginate(15);
        return view('admin.posts.index', compact('posts'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return view('admin.posts.create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            ...SeoFields::RULES,
            'title_ar' => 'required|string|max:255',
            'title_en' => 'required|string|max:255',
            'description_ar' => 'required|string',
            'description_en' => 'required|string',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:10240',
        ]);

        $validated['image'] = $this->replaceUpload($request, 'image', null, 'posts');

        Post::create($validated);

        return redirect()->route('admin.posts.index')->with('success', 'تم إضافة المقال بنجاح.');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Post $post)
    {
        return view('admin.posts.edit', compact('post'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Post $post)
    {
        $validated = $request->validate([
            ...SeoFields::RULES,
            'title_ar' => 'required|string|max:255',
            'title_en' => 'required|string|max:255',
            'description_ar' => 'required|string',
            'description_en' => 'required|string',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:10240',
        ]);

        $validated['image'] = $this->replaceUpload($request, 'image', $post->image, 'posts');

        $post->update($validated);

        return redirect()->route('admin.posts.index')->with('success', 'تم تحديث المقال بنجاح.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Post $post)
    {
        // Soft delete: the image stays with the row
        $post->delete();

        return redirect()->route('admin.posts.index')->with('success', 'تم حذف المقال بنجاح.');
    }
}
