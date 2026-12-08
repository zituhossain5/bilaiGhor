<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\BannerCategory;
use App\Models\Banner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Toastr;
use Image;
use File;
class BannerController extends Controller
{
    function __construct()
    {
         $this->middleware('permission:banner-list|banner-create|banner-edit|banner-delete', ['only' => ['index','store']]);
         $this->middleware('permission:banner-create', ['only' => ['create','store']]);
         $this->middleware('permission:banner-edit', ['only' => ['edit','update','active','inactive']]);
         $this->middleware('permission:banner-delete', ['only' => ['destroy']]);
    }

    public function index(Request $request)
    {
        $data = Banner::orderBy('id','DESC')->with('category')->get();
        return view('backEnd.banner.index',compact('data'));
    }
    public function create()
    {
        $categories = BannerCategory::orderBy('id','DESC')->select('id','name')->get();
        return view('backEnd.banner.create',compact('categories'));
    }
    public function store(Request $request)
    {
        $input = $this->validatedBanner($request, true);
        DB::transaction(function () use ($request, $input) {
            $this->assertPlacementAvailable((int) $input['category_id'], $input['status']);
            $input['image'] = $this->storeImage($request);
            Banner::create($input);
        });
        Toastr::success('Success','Data insert successfully');
        return redirect()->route('banners.index');
    }
    
    public function edit($id)
    {
        $edit_data = Banner::findOrFail($id);
        $categories = BannerCategory::select('id','name')->get();
        return view('backEnd.banner.edit',compact('edit_data','categories'));
    }
    
    public function update(Request $request)
    {
        $input = $this->validatedBanner($request, false);
        $update_data = Banner::findOrFail($request->validate(['id' => 'required|integer|exists:banners,id'])['id']);
        $oldImage = $update_data->image;
        DB::transaction(function () use ($request, $input, $update_data) {
            $this->assertPlacementAvailable((int) $input['category_id'], $input['status'], $update_data->id);
            if ($request->hasFile('image')) {
                $input['image'] = $this->storeImage($request);
            }
            $update_data->update($input);
        });
        if ($request->hasFile('image')) {
            $oldFile = realpath(base_path((string) $oldImage));
            $uploadRoot = realpath(base_path('public/uploads/banner'));
            if ($oldFile && $uploadRoot && str_starts_with($oldFile, $uploadRoot.DIRECTORY_SEPARATOR)
                && ! Banner::where('image', $oldImage)->exists()) {
                File::delete($oldFile);
            }
        }

        Toastr::success('Success','Data update successfully');
        return redirect()->route('banners.index');
    }
 
    public function inactive(Request $request)
    {
        $inactive = Banner::findOrFail($request->hidden_id);
        $inactive->status = 0;
        $inactive->save();
        Toastr::success('Success','Data inactive successfully');
        return redirect()->back();
    }
    public function active(Request $request)
    {
        DB::transaction(function () use ($request) {
            $active = Banner::findOrFail($request->hidden_id);
            $this->assertPlacementAvailable((int) $active->category_id, 1, $active->id);
            $active->status = 1;
            $active->save();
        });
        Toastr::success('Success','Data active successfully');
        return redirect()->back();
    }
    public function destroy(Request $request)
    {
        $delete_data = Banner::findOrFail($request->hidden_id);
        $delete_data->delete();
        Toastr::success('Success','Data delete successfully');
        return redirect()->back();
    }

    private function validatedBanner(Request $request, bool $creating): array
    {
        $input = $request->validate([
            'category_id' => 'required|integer|exists:banner_categories,id',
            'link' => 'required|string|max:255',
            'image_alt' => ($creating ? 'required' : 'nullable').'|string|max:255',
            'image' => ($creating ? 'required' : 'nullable').'|image|mimes:jpeg,png,webp,gif|max:10240',
            'status' => 'sometimes|boolean',
            'title' => 'nullable|string|max:255',
            'highlight_text' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'button_text' => 'nullable|string|max:255',
            'button_link' => 'nullable|string|max:255',
            'sort_order' => 'nullable|integer|min:0',
        ]);
        $link = trim($input['link']);
        $this->validateDestination($link, 'link');
        if (filled($input['button_link'] ?? null)) {
            $this->validateDestination(trim($input['button_link']), 'button_link');
        }
        unset($input['image']);
        $input['link'] = $link;
        $input['status'] = $request->boolean('status') ? 1 : 0;
        return $input;
    }

    private function validateDestination(string $link, string $field): void
    {
        if ($link === '' || str_starts_with($link, '//') || preg_match('/[\x00-\x1F\x7F]/', $link)
            || (preg_match('/^[a-z][a-z0-9+.-]*:/i', $link) && ! preg_match('#^https?://#i', $link))) {
            throw ValidationException::withMessages([$field => 'Enter a safe website URL or local path.']);
        }
    }

    private function assertPlacementAvailable(int $categoryId, int $status, ?int $exceptId = null): void
    {
        $category = BannerCategory::query()->whereKey($categoryId)->lockForUpdate()->firstOrFail();
        if (! $status || ! in_array($category->placement_key, [BannerCategory::HERO_TOP, BannerCategory::HERO_BOTTOM], true)) {
            return;
        }
        if (Banner::query()->where('category_id', $categoryId)->where('status', 1)
            ->when($exceptId, fn ($query) => $query->where('id', '!=', $exceptId))->exists()) {
            throw ValidationException::withMessages([
                'category_id' => 'Another active banner already exists for this placement.',
            ]);
        }
    }

    private function storeImage(Request $request): string
    {
        $directory = base_path('public/uploads/banner');
        File::ensureDirectoryExists($directory);
        $file = $request->file('image');
        $name = Str::uuid().'.'.$file->extension();
        $file->move($directory, $name);
        return 'public/uploads/banner/'.$name;
    }
}
