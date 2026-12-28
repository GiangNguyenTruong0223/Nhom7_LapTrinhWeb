<?php

namespace Modules\Inventory\Receipts;

use Illuminate\Http\{Request, Response};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class ReceiptPage
{
    public function index(): Response
    {
        return $this->page([]);
    }

    private function page(array $data, int $status = 200): Response
    {
        return response()->view('inventory::receipts', $data + [
            'ready'=>app()->bound(ReceiptSource::class), 'receipt'=>null, 'draft'=>null,
            'values'=>[], 'notice'=>null,
        ], $status)->header('Cache-Control', 'private, no-store');
    }

    public function lookup(Request $request): Response
    {
        if (!app()->bound(ReceiptSource::class)) {
            return $this->page([], 503);
        }
        $request->validate(['mode'=>'required|in:source,receipt']);
        $history = $request->input('mode') === 'receipt';
        $input = $request->validate($history ? ['receipt_id'=>'required|uuid'] : [
            'source_module'=>'required|string|max:40', 'source_id'=>'required|string|max:100',
            'source_version'=>'required|string|max:100', 'warehouse_id'=>'required|string|max:100',
            'location_id'=>'required|string|max:100', 'source_event_id'=>'required|string|max:160',
        ]);
        $values = ['mode'=>$request->input('mode')] + $input;
        $source = app(ReceiptSource::class);
        $user = $request->user();
        try {
            if ($history) {
                $receipt = DB::table('whs_receipts')->useWritePdo()->where('id', $input['receipt_id'])
                    ->first(['id','source_module','source_id','source_version','warehouse_id','location_id','confirmed_at']);
                abort_unless($receipt, 404);
                $source->authorize($user, $receipt->source_module, $receipt->source_id,
                    $receipt->warehouse_id, $receipt->location_id);
                $lines = DB::table('whs_receipt_lines')->useWritePdo()->where('receipt_id', $receipt->id)
                    ->orderBy('source_line_id')->get();
                return $this->page(compact('receipt','lines','values'));
            }

            // Read-only preview. Confirmation independently rechecks ACL, keys and version.
            [$draft, $lines] = DB::transaction(function () use ($source, $user, $input) {
                $source->authorize($user, $input['source_module'], $input['source_id'],
                    $input['warehouse_id'], $input['location_id']);
                $keys = $source->confirmationKeys($user, $input['source_module'],
                    $input['source_id'], $input['source_event_id']);
                foreach (['business_key','idempotency_key'] as $key) {
                    abort_unless(is_string($keys[$key] ?? null) && filled($keys[$key])
                        && mb_strlen($keys[$key]) <= 160, 409);
                }
                $reference = $input;
                unset($reference['source_event_id']);
                $reference['business_key'] = $keys['business_key'];
                $record = $source->lockForReceipt($user, $reference);
                foreach ($reference as $key=>$value) {
                    abort_unless(($record[$key] ?? null) === $value, 409);
                }
                $lines = $record['lines'] ?? [];
                abort_unless(is_array($lines) && array_is_list($lines) && $lines, 409);
                $seen = [];
                foreach ($lines as $line) {
                    foreach (['source_line_id','sku','uom'] as $field) {
                        abort_unless(is_string($line[$field] ?? null) && filled($line[$field]), 409);
                    }
                    abort_if(isset($seen[$line['source_line_id']]), 409);
                    $seen[$line['source_line_id']] = true;
                    foreach (['lot_required','expiry_required','serial_required'] as $flag) {
                        abort_unless(is_bool($line[$flag] ?? null), 409);
                    }
                    abort_unless(is_int($line['expected_qty'] ?? null)
                        && $line['expected_qty'] >= 0 && $line['expected_qty'] <= 9007199254740991, 409);
                }
                return [$input + ['business_key'=>$keys['business_key'],
                    'idempotency_key'=>$keys['idempotency_key'], 'request_id'=>(string) Str::uuid()], $lines];
            });
            $blocked = collect($lines)->contains('serial_required', true);
            return $this->page(compact('draft','lines','blocked','values'));
        } catch (HttpExceptionInterface $error) {
            $status = $error->getStatusCode();
            if ($history && $status === 403) {
                $status = 404;
            }
            $notice = match ($status) {
                403 => 'Bạn không có quyền nhận hàng tại kho hoặc vị trí này.',
                404 => 'Không tìm thấy phiếu trong phạm vi bạn được phép xem.',
                409 => 'Chưa xác minh được dữ liệu nguồn. Kiểm tra mã lần giao và phiên bản chứng từ.',
                default => 'Chưa thể tra cứu. Kiểm tra lại chứng từ hoặc thử lại sau.',
            };
            return $this->page(compact('values','notice'), $status);
        } catch (\Throwable $error) {
            report($error);
            return $this->page(['values'=>$values,'notice'=>'Không thể kết nối nguồn dữ liệu. Hãy thử lại sau.'], 503);
        }
    }
}
