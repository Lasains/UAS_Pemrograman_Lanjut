<?php

namespace App\Http\Controllers;

use App\Models\Category;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CategoryController extends Controller
{
    /**
     * Redirect ke halaman Master Bahan & Kategori.
     */
    public function index(): RedirectResponse
    {
        return redirect()->route('ingredients.index');
    }

    /**
     * Simpan kategori bahan baru.
     */
    public function store(Request $request): RedirectResponse
    {
        $payload = $this->validateCategoryPayload($request);

        try {
            Category::create($payload);
        } catch (UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages([
                'name' => 'Kategori dengan nama atau slug serupa sudah terdaftar.',
            ]);
        }

        return redirect()
            ->route('ingredients.index')
            ->with('success', "Kategori \"{$payload['name']}\" berhasil ditambahkan.");
    }

    /**
     * Perbarui nama kategori yang sudah ada.
     */
    public function update(Request $request, Category $category): RedirectResponse
    {
        $payload = $this->validateCategoryPayload($request, $category->id);

        try {
            $category->update($payload);
        } catch (UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages([
                'name' => 'Kategori dengan nama atau slug serupa sudah terdaftar.',
            ]);
        }

        return redirect()
            ->route('ingredients.index')
            ->with('success', "Kategori berhasil diperbarui menjadi \"{$category->name}\".");
    }

    /**
     * Validasi nama kategori sekaligus keunikan dan kelayakan slug yang dihasilkan.
     *
     * @return array{name: string, slug: string}
     */
    private function validateCategoryPayload(Request $request, ?int $ignoreId = null): array
    {
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('categories', 'name')->ignore($ignoreId),
                function (string $attribute, mixed $value, \Closure $fail) use ($ignoreId): void {
                    $slug = Str::slug(trim((string) $value));

                    if ($slug === '') {
                        $fail('Nama kategori harus mengandung minimal satu huruf atau angka yang valid.');
                        return;
                    }

                    $slugExists = Category::where('slug', $slug)
                        ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
                        ->exists();

                    if ($slugExists) {
                        $fail('Kategori dengan nama atau slug serupa sudah terdaftar.');
                    }
                },
            ],
        ], [
            'name.required' => 'Nama kategori wajib diisi.',
            'name.max'      => 'Nama kategori maksimal 100 karakter.',
            'name.unique'   => 'Kategori dengan nama ini sudah ada.',
        ]);

        $name = trim($validated['name']);

        return [
            'name' => $name,
            'slug' => Str::slug($name),
        ];
    }

    /**
     * Hapus kategori jika belum memiliki bahan baku terkait.
     */
    public function destroy(Category $category): RedirectResponse
    {
        if ($category->ingredients()->exists()) {
            return redirect()
                ->back()
                ->with('error', "Kategori \"{$category->name}\" tidak dapat dihapus karena masih digunakan oleh bahan baku.");
        }

        $name = $category->name;
        $category->delete();

        return redirect()
            ->route('ingredients.index')
            ->with('success', "Kategori \"{$name}\" berhasil dihapus.");
    }
}
