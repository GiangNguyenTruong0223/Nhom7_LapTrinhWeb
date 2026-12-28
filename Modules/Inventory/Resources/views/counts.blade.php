@extends('layouts.app')

@section('content')
<main class="container mx-auto px-4 py-6">
    <h1 class="text-2xl font-semibold">Kiểm kê tồn kho</h1>

    <form method="POST" action="{{ route('modules.inventory.counts.store') }}" class="mb-6">
        @csrf
        <label>Kho
            <input name="warehouse_id" required maxlength="100" value="{{ old('warehouse_id') }}">
        </label>
        <label>Vị trí
            <input name="location_id" maxlength="100" value="{{ old('location_id') }}">
        </label>
        <label>Mã chống trùng
            <input name="idempotency_key" required maxlength="160">
        </label>
        <button type="submit">Tạo đợt kiểm kê</button>
    </form>

    @if(session('error'))
        <p role="alert">{{ session('error') }}</p>
    @endif

    <table>
        <thead><tr><th>Mã đợt</th><th>Kho</th><th>Cutoff</th><th>Trạng thái</th></tr></thead>
        <tbody>
        @foreach($counts as $count)
            <tr>
                <td><a href="{{ route('modules.inventory.counts.index', ['count' => $count->id]) }}">{{ $count->id }}</a></td>
                <td>{{ $count->warehouse_id }}</td>
                <td>{{ $count->cutoff_at }}</td>
                <td>{{ $count->status }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    @foreach($lines as $line)
        <section>
            <h2>{{ $line->sku }} — {{ $line->location_id ?? '-' }}</h2>
            <p>Snapshot: {{ $line->snapshot_qty }} {{ $line->uom }}</p>
            @if($line->recount_required)
                <form method="POST" action="{{ route('modules.inventory.counts.recount', ['count' => $selectedId]) }}">
                    @csrf
                    <input type="hidden" name="line_id" value="{{ $line->id }}">
                    <input type="hidden" name="version" value="{{ $line->version }}">
                    <input type="number" name="recount_qty" min="0" required>
                    <button type="submit">Ghi số đếm lại</button>
                </form>
            @else
                <form method="POST" action="{{ route('modules.inventory.counts.submit', ['count' => $selectedId]) }}">
                    @csrf
                    <input type="hidden" name="line_id" value="{{ $line->id }}">
                    <input type="hidden" name="version" value="{{ $line->version }}">
                    <input type="number" name="counted_qty" min="0" value="{{ $line->counted_qty }}" required>
                    <button type="submit">Ghi số đếm</button>
                </form>
            @endif
        </section>
    @endforeach

    @if($selectedId)
        <form method="POST" action="{{ route('modules.inventory.counts.submitApproval', ['count' => $selectedId]) }}">
            @csrf
            <button type="submit">Chuyển chờ duyệt</button>
        </form>
        @can('approve Inventory')
        <form method="POST" action="{{ route('modules.inventory.counts.approve', ['count' => $selectedId]) }}">
            @csrf
            <input name="reason" maxlength="500" required>
            <input name="idempotency_key" maxlength="160" required>
            <button type="submit">Duyệt điều chỉnh</button>
        </form>
        @endcan
    @endif
</main>
@endsection
