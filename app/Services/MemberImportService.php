<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Csv as CsvReader;
use PhpOffice\PhpSpreadsheet\Reader\Exception as ReaderException;

class MemberImportService
{
    /**
     * @return array{
     *     rows: list<array{first_name: string, last_name: string, email: string, member_id: string, specialty: string|null, existing: bool, rowNumber: int}>,
     *     errors: list<array{row: int, message: string}>,
     *     duplicateCount: int
     * }
     */
    public function preview(UploadedFile $file): array
    {
        $values = $this->readSpreadsheet($file->getRealPath(), $file->getClientOriginalExtension());

        if ($values === []) {
            throw ValidationException::withMessages(['file' => 'The spreadsheet is empty.']);
        }

        $headers = array_map(fn (mixed $value): string => $this->normalizeHeader((string) $value), array_shift($values));
        $requiredHeaders = ['first_name', 'last_name', 'email', 'member_id'];
        if (array_diff($requiredHeaders, $headers) !== [] || count($headers) !== count(array_unique($headers))) {
            throw ValidationException::withMessages([
                'file' => 'The file must have unique first_name, last_name, email and member_id columns. specialty is optional.',
            ]);
        }

        if (count($values) > 5000) {
            throw ValidationException::withMessages(['file' => 'Imports are limited to 5,000 member rows per file.']);
        }

        $rows = [];
        $errors = [];
        $seenEmails = [];
        $seenMemberIds = [];
        $duplicateCount = 0;

        foreach ($values as $index => $line) {
            if (collect($line)->every(fn (mixed $value): bool => trim((string) $value) === '')) {
                continue;
            }

            $row = [];
            foreach ($headers as $column => $header) {
                if ($header !== '') {
                    $row[$header] = trim((string) ($line[$column] ?? ''));
                }
            }

            $firstName = trim((string) preg_replace('/^\s*Dr\.?\s*/i', '', $row['first_name'] ?? ''));
            $normalized = [
                'first_name' => $firstName,
                'last_name' => trim($row['last_name'] ?? ''),
                'email' => Str::lower(trim($row['email'] ?? '')),
                'member_id' => trim($row['member_id'] ?? ''),
                'specialty' => trim($row['specialty'] ?? '') ?: null,
            ];
            $validator = Validator::make($normalized, [
                'first_name' => ['required', 'string', 'max:255'],
                'last_name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email:rfc', 'max:255'],
                'member_id' => ['required', 'string', 'max:255'],
                'specialty' => ['nullable', 'string', 'max:255'],
            ]);

            $rowNumber = $index + 2;
            if ($validator->fails()) {
                $errors[] = ['row' => $rowNumber, 'message' => $validator->errors()->first()];

                continue;
            }

            $emailKey = Str::lower($normalized['email']);
            $memberKey = Str::lower($normalized['member_id']);
            if (isset($seenEmails[$emailKey]) || isset($seenMemberIds[$memberKey])) {
                $errors[] = ['row' => $rowNumber, 'message' => 'This email or member ID appears more than once in the file.'];

                continue;
            }
            $seenEmails[$emailKey] = true;
            $seenMemberIds[$memberKey] = true;

            $emailMatch = User::query()->whereRaw('LOWER(email) = ?', [$emailKey])->first(['id', 'member_id', 'role']);
            $memberMatch = User::query()->whereRaw('LOWER(member_id) = ?', [$memberKey])->first(['id', 'email', 'role']);

            if (($emailMatch && $emailMatch->role !== 'voter')
                || ($memberMatch && $memberMatch->role !== 'voter')
                || ($emailMatch && $memberMatch && $emailMatch->isNot($memberMatch))
                || ($emailMatch && $emailMatch->member_id && Str::lower($emailMatch->member_id) !== $memberKey)
                || ($memberMatch && Str::lower($memberMatch->email) !== $emailKey)) {
                $errors[] = ['row' => $rowNumber, 'message' => 'The email or member ID conflicts with another account.'];

                continue;
            }

            $normalized['existing'] = $emailMatch !== null || $memberMatch !== null;
            $normalized['rowNumber'] = $rowNumber;
            if ($normalized['existing']) {
                $duplicateCount++;
            }
            $rows[] = $normalized;
        }

        if ($rows === [] && $errors === []) {
            $errors[] = ['row' => 0, 'message' => 'No member rows were found in the file.'];
        }

        return [
            'rows' => $rows,
            'errors' => $errors,
            'duplicateCount' => $duplicateCount,
        ];
    }

    /**
     * Read the first sheet of an Excel or CSV file as raw cell values. The
     * file's contents must match its extension. A UTF-8 byte-order mark is
     * removed from CSV input.
     *
     * @return list<list<mixed>>
     */
    public function readSpreadsheet(string $path, string $extension): array
    {
        $readerType = match (strtolower($extension)) {
            'xls' => 'Xls',
            'xlsx' => 'Xlsx',
            'csv' => 'Csv',
            default => null,
        };

        if ($readerType === null) {
            throw ValidationException::withMessages(['file' => 'Upload an Excel (.xls or .xlsx) or CSV (.csv) file.']);
        }

        try {
            $identifiedType = IOFactory::identify($path);
            if ($identifiedType !== $readerType) {
                throw ValidationException::withMessages(['file' => 'The selected file extension does not match its contents.']);
            }

            $reader = IOFactory::createReader($identifiedType);
            $reader->setReadDataOnly(true);
            if ($reader instanceof CsvReader) {
                $reader->setInputEncoding('UTF-8');
            }

            return $reader->load($path)->getActiveSheet()->toArray(null, false, false, false);
        } catch (ReaderException $exception) {
            throw ValidationException::withMessages(['file' => 'The spreadsheet could not be read. Check the file and try again.']);
        }
    }

    private function normalizeHeader(string $header): string
    {
        $normalized = Str::snake(trim($header));

        return match ($normalized) {
            'firstname', 'given_name' => 'first_name',
            'lastname', 'family_name', 'surname' => 'last_name',
            'email_address' => 'email',
            'memberid' => 'member_id',
            default => $normalized,
        };
    }
}
