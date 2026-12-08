<?php

namespace App\Support;

use App\Models\Invoice;
use App\Models\InvoicePayment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ReceiptImageHelper
{
    /**
     * Validate numeric GCash reference numbers and prevent reusing a reference number
     * that is already recorded in any invoice or payment installment.
     *
     * @return list<mixed>
     */
    public static function gcashReferenceRules(?string $paymentMethod = null): array
    {
        return [
            'nullable',
            'string',
            'max:100',
            'required_if:payment_method,gcash',
            'regex:/^\d+$/',
            function (string $attribute, mixed $value, \Closure $fail) use ($paymentMethod): void {
                if ($paymentMethod !== null && $paymentMethod !== Invoice::METHOD_GCASH) {
                    return;
                }

                $ref = trim((string) $value);
                if ($ref === '') {
                    return;
                }

                $existsInInvoices = Invoice::where('gcash_reference_number', $ref)->exists();
                $existsInPayments = Schema::hasTable('invoice_payments')
                    && InvoicePayment::where('gcash_reference_number', $ref)->exists();

                if ($existsInInvoices || $existsInPayments) {
                    $fail('This GCash Reference Number has already been used in another payment. Please enter a unique GCash Reference Number.');
                }
            },
        ];
    }
    /**
     * Build validation rules for optional GCash receipt uploads without requiring php_fileinfo.
     *
     * @return list<mixed>
     */
    public static function validationRules(): array
    {
        $rules = ['nullable', 'file', 'max:8192'];

        if (extension_loaded('fileinfo')) {
            $rules[] = 'image';
            $rules[] = 'mimes:jpeg,jpg,png,webp';

            return $rules;
        }

        $rules[] = function (string $attribute, mixed $value, \Closure $fail): void {
            if (! $value instanceof UploadedFile || ! $value->isValid()) {
                $fail('The uploaded GCash screenshot is invalid.');

                return;
            }

            if (self::inspect($value) === null) {
                $fail('The GCash screenshot must be a valid JPEG, PNG, or WEBP image.');
            }
        };

        return $rules;
    }

    /**
     * Inspect an uploaded image file via its binary header without requiring php_fileinfo.
     *
     * @return array{ext: string, mime: string}|null
     */
    public static function inspect(UploadedFile $file): ?array
    {
        $realPath = $file->getRealPath();
        if (! is_string($realPath) || $realPath === '' || ! is_file($realPath)) {
            return null;
        }

        $info = @getimagesize($realPath);
        if (! is_array($info) || ! isset($info[2])) {
            return null;
        }

        return match ($info[2]) {
            IMAGETYPE_JPEG => ['ext' => 'jpg', 'mime' => 'image/jpeg'],
            IMAGETYPE_PNG => ['ext' => 'png', 'mime' => 'image/png'],
            IMAGETYPE_WEBP => ['ext' => 'webp', 'mime' => 'image/webp'],
            default => null,
        };
    }

    /**
     * Store the uploaded GCash receipt on local disk (with safe filename) and encode for DB storage.
     *
     * @return array{path: string|false, data: string|null, mime: string|null}
     */
    public static function store(UploadedFile $file): array
    {
        $meta = self::inspect($file);
        $ext = $meta['ext'] ?? strtolower($file->getClientOriginalExtension() ?: 'png');
        if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $ext = 'png';
        }

        $mime = $meta['mime'] ?? ($file->getClientMimeType() ?: 'image/png');
        $filename = Str::random(40) . '.' . $ext;
        $rawBytes = @file_get_contents($file->getRealPath());
        $data = $rawBytes !== false ? base64_encode($rawBytes) : null;

        if (extension_loaded('fileinfo')) {
            $path = Storage::disk('local')->putFileAs('gcash-receipts', $file, $filename);
        } else {
            $targetDir = storage_path('app/private/gcash-receipts');
            if (! is_dir($targetDir)) {
                @mkdir($targetDir, 0775, true);
            }
            $written = $rawBytes !== false && @file_put_contents($targetDir . DIRECTORY_SEPARATOR . $filename, $rawBytes) !== false;
            $path = $written ? 'gcash-receipts/' . $filename : false;
        }

        return [
            'path' => $path,
            'data' => $data,
            'mime' => $data !== null ? $mime : null,
        ];
    }
}
