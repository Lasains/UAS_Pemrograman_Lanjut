<?php

namespace App\Http\Requests;

use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateBatchRequest extends FormRequest
{
    /**
     * Hanya supervisor yang boleh update (sudah dihandle middleware route).
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Aturan validasi untuk update (koreksi) data batch.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $batchId = $this->route('batch')?->id;

        return [
            'ingredient_id' => [
                'sometimes',
                'required',
                'integer',
                Rule::exists('ingredients', 'id'),
            ],

            'batch_code' => [
                'sometimes',
                'required',
                'string',
                'max:50',
                Rule::unique('ingredient_batches', 'batch_code')->ignore($batchId),
            ],

            'initial_stock' => [
                'sometimes',
                'required',
                'numeric',
                'min:0.01',
                'max:99999999.99',
            ],

            'current_stock' => [
                'sometimes',
                'required',
                'numeric',
                'min:0',
                'max:99999999.99',
            ],

            'cost_per_unit' => [
                'sometimes',
                'required',
                'numeric',
                'min:0',
                'max:99999999.99',
            ],

            'received_date' => [
                'sometimes',
                'required',
                'date',
                'before_or_equal:today',
            ],

            'expiry_date' => [
                'sometimes',
                'required',
                'date',
            ],

            'notes' => [
                'nullable',
                'string',
                'max:500',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ingredient_id.exists'          => 'Bahan yang dipilih tidak ditemukan dalam sistem.',
            'batch_code.required'           => 'Kode batch wajib diisi.',
            'batch_code.unique'             => 'Kode batch ini sudah digunakan oleh batch lain.',
            'initial_stock.min'             => 'Stok awal minimal 0.01 unit.',
            'current_stock.min'             => 'Stok saat ini tidak boleh negatif.',
            'received_date.before_or_equal' => 'Tanggal terima tidak boleh di masa depan.',
        ];
    }

    /**
     * Normalisasi kode batch sebelum validasi berjalan.
     */
    protected function prepareForValidation(): void
    {
        if ($this->filled('batch_code')) {
            $this->merge([
                'batch_code' => trim(strtoupper((string) $this->batch_code)),
            ]);
        }
    }

    /**
     * Validasi lintas-kolom dengan fallback nilai tersimpan di database untuk partial PATCH.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['received_date', 'expiry_date', 'initial_stock', 'current_stock'])) {
                    return;
                }

                $batch = $this->route('batch');
                if (! $batch) {
                    return;
                }

                $effectiveReceived = $this->input('received_date', $batch->received_date?->toDateString());
                $effectiveExpiry = $this->input('expiry_date', $batch->expiry_date?->toDateString());

                if ($effectiveReceived && $effectiveExpiry) {
                    $received = Carbon::parse($effectiveReceived)->startOfDay();
                    $expiry = Carbon::parse($effectiveExpiry)->startOfDay();

                    if ($expiry->lte($received)) {
                        $targetField = $this->exists('expiry_date') ? 'expiry_date' : 'received_date';
                        $validator->errors()->add(
                            $targetField,
                            $targetField === 'expiry_date'
                                ? 'Tanggal kedaluwarsa harus setelah tanggal terima.'
                                : 'Tanggal terima harus lebih awal dari tanggal kedaluwarsa.'
                        );
                    }

                    if ($this->exists('expiry_date') && $batch->status === 'active' && $expiry->lte(Carbon::today())) {
                        $validator->errors()->add(
                            'expiry_date',
                            'Tanggal kedaluwarsa batch aktif harus di masa depan (setelah hari ini).'
                        );
                    }
                }

                $effectiveInitial = (float) $this->input('initial_stock', $batch->initial_stock);
                $effectiveCurrent = (float) $this->input('current_stock', $batch->current_stock);

                if ($effectiveCurrent > $effectiveInitial) {
                    $validator->errors()->add(
                        'current_stock',
                        "Sisa stok tidak boleh melebihi stok awal ({$effectiveInitial})."
                    );
                }
            },
        ];
    }
}
