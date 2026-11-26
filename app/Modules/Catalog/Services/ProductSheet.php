<?php

namespace App\Modules\Catalog\Services;

use App\Modules\Catalog\Exports\ProductsExport;
use App\Modules\Catalog\Models\Allergen;
use App\Modules\Catalog\Models\Brand;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\DietaryTag;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Shared\Http\BusinessException;
use Illuminate\Http\UploadedFile;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;

final class ProductSheet
{
    public const HEADERS = [
        'name_ar', 'name_en', 'description_ar', 'description_en', 'ingredients_ar', 'ingredients_en',
        'sku', 'price_piasters', 'category_slug', 'brand_slug', 'allergen_codes', 'dietary_tag_codes',
        'serving_size', 'serving_unit',
        'per_100_calories', 'per_100_protein', 'per_100_carbs', 'per_100_sugar', 'per_100_fat', 'per_100_fiber', 'per_100_sodium',
        'per_serving_calories', 'per_serving_protein', 'per_serving_carbs', 'per_serving_sugar', 'per_serving_fat', 'per_serving_fiber', 'per_serving_sodium',
    ];

    /**
     * @return array{rows: array<int, array<string, mixed>>, rejected: array<int, array<string, mixed>>}
     */
    public function classify(UploadedFile $file): array
    {
        $table = $this->read($file);
        $header = array_map(fn ($cell) => strtolower(trim((string) $cell)), $table[0] ?? []);
        $missing = array_diff(['name_ar', 'name_en', 'sku', 'price_piasters', 'category_slug', 'brand_slug'], $header);
        if ($missing !== []) {
            throw new BusinessException('validation_error', [
                'ar' => 'أعمدة الملف غير مكتملة',
                'en' => 'The spreadsheet is missing required columns',
            ], 422, 'file');
        }
        $index = array_flip($header);
        $accepted = [];
        $rejected = [];
        $seen = [];
        foreach (array_slice($table, 1) as $offset => $cells) {
            $rowNumber = $offset + 2;
            $row = [];
            foreach (self::HEADERS as $column) {
                $row[$column] = array_key_exists($column, $index) ? trim((string) ($cells[$index[$column]] ?? '')) : '';
            }
            if (implode('', $row) === '') {
                continue;
            }
            if (is_numeric($row['price_piasters']) && floor((float) $row['price_piasters']) == (float) $row['price_piasters']) {
                $row['price_piasters'] = (string) (int) $row['price_piasters'];
            }
            $error = $this->validate($row, $seen);
            if ($error !== null) {
                $rejected[] = ['row' => $rowNumber, 'code' => 'validation_error', 'message' => $error];
                continue;
            }
            $seen[$row['sku']] = true;
            $accepted[] = $this->payload($row);
        }

        return ['rows' => $accepted, 'rejected' => $rejected];
    }

    public function exportBinary(): string
    {
        $rows = [];
        Product::query()->with(['variants', 'category', 'brand', 'allergens', 'dietaryTags', 'nutrition'])->orderBy('id')->each(function (Product $product) use (&$rows) {
            foreach ($product->variants as $variant) {
                $nutrition = $product->nutrition;
                $rows[] = [
                    $product->name_ar,
                    $product->name_en,
                    (string) $product->description_ar,
                    (string) $product->description_en,
                    (string) $product->ingredients_ar,
                    (string) $product->ingredients_en,
                    $variant->sku,
                    (int) $variant->price_piasters,
                    $product->category?->slug,
                    $product->brand?->slug,
                    $product->allergens->pluck('code')->implode(','),
                    $product->dietaryTags->pluck('code')->implode(','),
                    $nutrition?->serving_size ?? 0,
                    $nutrition?->serving_unit ?? 'g',
                    $nutrition?->per_100_calories ?? 0,
                    $nutrition?->per_100_protein ?? 0,
                    $nutrition?->per_100_carbs ?? 0,
                    $nutrition?->per_100_sugar ?? 0,
                    $nutrition?->per_100_fat ?? 0,
                    $nutrition?->per_100_fiber ?? 0,
                    $nutrition?->per_100_sodium ?? 0,
                    $nutrition?->per_serving_calories ?? 0,
                    $nutrition?->per_serving_protein ?? 0,
                    $nutrition?->per_serving_carbs ?? 0,
                    $nutrition?->per_serving_sugar ?? 0,
                    $nutrition?->per_serving_fat ?? 0,
                    $nutrition?->per_serving_fiber ?? 0,
                    $nutrition?->per_serving_sodium ?? 0,
                ];
            }
        });

        return Excel::raw(new ProductsExport($rows), ExcelFormat::XLSX);
    }

    private function read(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        if (! in_array($extension, ['xlsx', 'xls', 'csv'], true)) {
            throw new BusinessException('validation_error', [
                'ar' => 'الملف يجب أن يكون Excel أو CSV',
                'en' => 'The file must be an Excel workbook or CSV',
            ], 422, 'file');
        }
        $type = match ($extension) {
            'csv' => 'Csv',
            'xls' => 'Xls',
            default => 'Xlsx',
        };
        $reader = IOFactory::createReader($type);

        return array_values($reader->load($file->getRealPath())->getActiveSheet()->toArray(null, true, true, false));
    }

    /**
     * @param  array<string, string>  $row
     * @param  array<string, bool>  $seen
     * @return array{ar: string, en: string}|null
     */
    private function validate(array $row, array $seen): ?array
    {
        if ($row['name_ar'] === '' || $row['name_en'] === '') {
            return ['ar' => 'الاسم باللغتين مطلوب', 'en' => 'Both names are required'];
        }
        foreach (['description', 'ingredients'] as $field) {
            $ar = $row[$field.'_ar'];
            $en = $row[$field.'_en'];
            if (($ar === '') !== ($en === '')) {
                return ['ar' => 'الحقل الثنائي يحتاج اللغتين', 'en' => 'A bilingual field needs both languages'];
            }
        }
        if ($row['sku'] === '') {
            return ['ar' => 'SKU مطلوب', 'en' => 'SKU is required'];
        }
        if (isset($seen[$row['sku']]) || ProductVariant::query()->where('sku', $row['sku'])->exists()) {
            return ['ar' => 'SKU مكرر', 'en' => 'Duplicate SKU'];
        }
        if (! ctype_digit($row['price_piasters'])) {
            return ['ar' => 'السعر بالقروش غير صالح', 'en' => 'Price in piasters is invalid'];
        }
        if (Category::query()->where('slug', $row['category_slug'])->doesntExist()) {
            return ['ar' => 'التصنيف غير موجود', 'en' => 'Category was not found'];
        }
        if (Brand::query()->where('slug', $row['brand_slug'])->doesntExist()) {
            return ['ar' => 'البراند غير موجود', 'en' => 'Brand was not found'];
        }
        foreach ($this->codes($row['allergen_codes']) as $code) {
            if (Allergen::query()->where('code', $code)->doesntExist()) {
                return ['ar' => 'كود حساسية غير معروف', 'en' => 'Unknown allergen code'];
            }
        }
        foreach ($this->codes($row['dietary_tag_codes']) as $code) {
            if (DietaryTag::query()->where('code', $code)->doesntExist()) {
                return ['ar' => 'وسم غذائي غير معروف', 'en' => 'Unknown dietary tag'];
            }
        }
        foreach (['calories', 'protein', 'carbs', 'sugar', 'fat', 'fiber', 'sodium'] as $nutrient) {
            foreach (['per_100', 'per_serving'] as $prefix) {
                $value = $row[$prefix.'_'.$nutrient];
                if ($value !== '' && ! is_numeric($value)) {
                    return ['ar' => 'رقم تغذية غير صالح', 'en' => 'A nutrition number is invalid'];
                }
            }
        }

        return null;
    }

    /**
     * @param  array<string, string>  $row
     * @return array<string, mixed>
     */
    private function payload(array $row): array
    {
        $nutrition = ['serving_size' => $row['serving_size'] === '' ? 0 : (float) $row['serving_size'], 'serving_unit' => $row['serving_unit'] === '' ? 'g' : $row['serving_unit']];
        foreach (['per_100', 'per_serving'] as $prefix) {
            $nutrition[$prefix] = [];
            foreach (['calories', 'protein', 'carbs', 'sugar', 'fat', 'fiber', 'sodium'] as $nutrient) {
                $value = $row[$prefix.'_'.$nutrient];
                $nutrition[$prefix][$nutrient] = $value === '' ? 0 : (float) $value;
            }
        }
        $input = [
            'category_id' => Category::query()->where('slug', $row['category_slug'])->value('id'),
            'brand_id' => Brand::query()->where('slug', $row['brand_slug'])->value('id'),
            'status' => 'active',
            'name' => ['ar' => $row['name_ar'], 'en' => $row['name_en']],
            'allergen_ids' => Allergen::query()->whereIn('code', $this->codes($row['allergen_codes']))->pluck('id')->all(),
            'dietary_tag_ids' => DietaryTag::query()->whereIn('code', $this->codes($row['dietary_tag_codes']))->pluck('id')->all(),
            'nutrition' => $nutrition,
            'variants' => [[
                'sku' => $row['sku'],
                'name' => ['ar' => $row['name_ar'], 'en' => $row['name_en']],
                'price_piasters' => (int) $row['price_piasters'],
            ]],
        ];
        if ($row['description_ar'] !== '') {
            $input['description'] = ['ar' => $row['description_ar'], 'en' => $row['description_en']];
        }
        if ($row['ingredients_ar'] !== '') {
            $input['ingredients'] = ['ar' => $row['ingredients_ar'], 'en' => $row['ingredients_en']];
        }

        return $input;
    }

    /**
     * @return list<string>
     */
    private function codes(string $value): array
    {
        if (trim($value) === '') {
            return [];
        }

        return array_values(array_filter(array_map('trim', explode(',', $value))));
    }
}
