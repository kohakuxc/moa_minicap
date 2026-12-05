@extends('patient.layout')

@section('title', 'Eyewear Frame Showcase')

@section('content')
<div class="patient-page-head">
    <div>
        <h1>Find frames that fit <em>your signature style.</em></h1>
        <p>Preview handcrafted titanium, acetate, and ultem frames offered at M.O.A Optical Clinic before your visit.</p>
    </div>
</div>

<!-- Filters Bar -->
<form method="GET" action="{{ route('patient.eyewear', [], false) }}" style="background: #FAF7F2; border: 1px solid #EBE4DC; border-radius: 12px; padding: 16px 20px; margin-bottom: 28px; display: flex; flex-wrap: wrap; gap: 12px; align-items: flex-end;">
    <label style="flex: 1.5; min-width: 180px; display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
        Search Brand / Model
        <input type="text" name="q" value="{{ request('q') }}" placeholder="e.g. Titanium, Komorebi, Amber..." style="padding: 8px 12px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 13px;">
    </label>

    <label style="flex: 1; min-width: 140px; display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
        Face Shape
        <select name="shape" style="padding: 8px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 13px;">
            <option value="">All Shapes</option>
            <option value="round" @selected(request('shape') === 'round')>Round</option>
            <option value="rectangular" @selected(request('shape') === 'rectangular')>Rectangular</option>
            <option value="cat-eye" @selected(request('shape') === 'cat-eye')>Cat-Eye</option>
            <option value="aviator" @selected(request('shape') === 'aviator')>Aviator</option>
            <option value="geometric" @selected(request('shape') === 'geometric')>Geometric</option>
        </select>
    </label>

    <label style="flex: 1; min-width: 140px; display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
        Category
        <select name="category" style="padding: 8px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 13px;">
            <option value="">All Styles</option>
            <option value="spectacle" @selected(request('category') === 'spectacle')>Prescription Glasses</option>
            <option value="sunglasses" @selected(request('category') === 'sunglasses')>Sunglasses</option>
            <option value="reading" @selected(request('category') === 'reading')>Reading Glasses</option>
        </select>
    </label>

    <label style="flex: 1; min-width: 140px; display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600;">
        Material
        <select name="material" style="padding: 8px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 13px;">
            <option value="">All Materials</option>
            <option value="titanium" @selected(request('material') === 'titanium')>Pure Titanium</option>
            <option value="acetate" @selected(request('material') === 'acetate')>Handcrafted Acetate</option>
            <option value="ultem" @selected(request('material') === 'ultem')>Lightweight Ultem</option>
        </select>
    </label>

    <button type="submit" class="button button-teal" style="padding: 9px 18px; font-size: 13px;">
        Filter
    </button>
    @if(request()->anyFilled(['q', 'shape', 'category', 'material', 'gender']))
        <a href="{{ route('patient.eyewear', [], false) }}" class="button button-quiet" style="font-size: 13px; padding: 9px 14px;">Reset</a>
    @endif
</form>

@php
    $categoryLabels = [
        'spectacle' => 'Prescription Glasses',
        'sunglasses' => 'Sunglasses',
        'reading' => 'Reading Glasses',
        'kids' => 'Kids Frames',
    ];
    $genderLabels = [
        'unisex' => 'Unisex',
        'mens' => "Men's",
        'womens' => "Women's",
        'kids' => 'Kids',
    ];
@endphp

<!-- Frames Grid -->
<div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(290px, 1fr)); gap: 24px; margin-bottom: 32px;">
    @forelse($frames as $frame)
    @php
        $available = $frame->availableStock();
        if ($available <= 0) {
            $stockLabel = 'Out of Stock';
            $stockTone = 'out';
        } elseif ($frame->isLowStock()) {
            $stockLabel = "Limited Stock ({$available} left)";
            $stockTone = 'low';
        } else {
            $stockLabel = 'Available in Clinic';
            $stockTone = 'in';
        }

        $previewPayload = [
            'brand' => $frame->brand,
            'model_name' => $frame->model_name,
            'shape' => ucfirst($frame->shape),
            'category' => $categoryLabels[$frame->category] ?? ucfirst($frame->category),
            'material' => ucfirst($frame->material),
            'color' => $frame->color,
            'gender' => $genderLabels[$frame->gender] ?? ucfirst($frame->gender),
            'dimensions' => "{$frame->eye_size}-{$frame->bridge_size}-{$frame->temple_length}",
            'eye_size' => "{$frame->eye_size} mm",
            'bridge_size' => "{$frame->bridge_size} mm",
            'temple_length' => "{$frame->temple_length} mm",
            'price' => '₱' . number_format((float) $frame->retail_price, 2),
            'image_url' => $frame->image_url ?: '/asset/img/prescription.png',
            'stock_label' => $stockLabel,
            'stock_tone' => $stockTone,
        ];
    @endphp
    <article style="background: #fff; border: 1px solid #E5DFD7; border-radius: 12px; padding: 20px; display: flex; flex-direction: column; justify-content: space-between; box-shadow: 0 2px 6px rgba(0,0,0,0.03); transition: transform 0.2s ease, box-shadow 0.2s ease;">
        <div>
            <button
                type="button"
                data-open-frame-preview
                data-frame='@json($previewPayload)'
                aria-label="Preview {{ $frame->brand }} {{ $frame->model_name }}"
                style="width: 100%; height: 160px; display: flex; align-items: center; justify-content: center; background: #FAF7F2; border: 0; border-radius: 8px; margin-bottom: 16px; overflow: hidden; position: relative; cursor: pointer; padding: 0;">
                <img src="{{ $frame->image_url ?: '/asset/img/prescription.png' }}" alt="{{ $frame->brand }} {{ $frame->model_name }}" style="max-height: 120px; object-fit: contain;">
                <span style="position: absolute; top: 10px; right: 10px; font-size: 10px; font-weight: 700; text-transform: uppercase; padding: 3px 8px; border-radius: 4px; background: rgba(159, 101, 44, 0.15); color: var(--moa-bronze);">
                    {{ ucfirst($frame->shape) }}
                </span>
            </button>

            <div style="font-size: 11px; text-transform: uppercase; color: var(--moa-slate); font-weight: 700; letter-spacing: 0.5px;">
                {{ $frame->brand }}
            </div>
            <h2 style="margin: 4px 0 6px; font-size: 18px; font-family: 'Alegreya SC', serif;">
                {{ $frame->model_name }}
            </h2>

            <div style="display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 12px;">
                <span class="staff-role-badge" style="font-size: 10px;">{{ ucfirst($frame->material) }}</span>
                <span class="staff-role-badge" style="font-size: 10px; background: #F2EBE3;">{{ $frame->color }}</span>
                <span class="staff-role-badge" style="font-size: 10px; background: #E8F4F2; color: #164e63;">
                    Size: {{ $frame->eye_size }}-{{ $frame->bridge_size }}-{{ $frame->temple_length }}
                </span>
            </div>
        </div>

        <div style="border-top: 1px solid #EFEAE3; padding-top: 14px; display: flex; justify-content: space-between; align-items: center; gap: 10px;">
            <div>
                <div style="font-size: 11px; color: var(--moa-slate);">Retail Price</div>
                <div style="font: 700 20px/1 'Alegreya SC', serif; color: var(--moa-bronze);">
                    ₱{{ number_format($frame->retail_price, 2) }}
                </div>
            </div>

            <button
                type="button"
                class="button button-quiet"
                data-open-frame-preview
                data-frame='@json($previewPayload)'
                style="font-size: 11px; padding: 6px 12px; border-color: var(--moa-bronze); color: var(--moa-bronze); display: inline-flex; align-items: center; gap: 4px;">
                <i class="bx bx-show"></i> Preview
            </button>
        </div>
    </article>
    @empty
    <div style="grid-column: 1 / -1; text-align: center; padding: 40px; color: var(--moa-slate); background: #FAF7F2; border-radius: 12px;">
        <h3>No frames found matching your selected criteria.</h3>
        <p>Try resetting your filters or search keywords.</p>
    </div>
    @endforelse
</div>

{{ $frames->links() }}

@push('modals')
<div class="modal-backdrop" data-frame-preview-modal hidden>
    <section class="modal frame-preview-modal" role="dialog" aria-modal="true" aria-labelledby="frame-preview-title" style="max-width: 740px; padding: 32px;">
        <button class="modal-close" type="button" data-close-frame-preview aria-label="Close preview">×</button>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 24px; align-items: start;">
            <div style="background: #FAF7F2; border: 1px solid #EBE4DC; border-radius: 12px; padding: 24px; min-height: 250px; display: flex; flex-direction: column; align-items: center; justify-content: center; position: relative;">
                <span data-preview-shape style="position: absolute; top: 12px; left: 12px; font-size: 10px; font-weight: 700; text-transform: uppercase; padding: 4px 9px; border-radius: 4px; background: rgba(159, 101, 44, 0.15); color: var(--moa-bronze);"></span>
                <span data-preview-stock style="position: absolute; top: 12px; right: 12px; font-size: 10px; font-weight: 700; padding: 4px 10px; border-radius: 999px;"></span>
                <img data-preview-image src="/asset/img/prescription.png" alt="Frame preview" style="max-width: 100%; max-height: 190px; object-fit: contain; margin-top: 16px;">
            </div>

            <div>
                <div data-preview-brand style="font-size: 11px; text-transform: uppercase; color: var(--moa-slate); font-weight: 700; letter-spacing: 0.6px;"></div>
                <h2 id="frame-preview-title" data-preview-model style="margin: 6px 0 10px; font-size: 28px; line-height: 1.15; font-family: 'Alegreya SC', serif;"></h2>
                <div style="margin-bottom: 18px;">
                    <span style="font-size: 11px; color: var(--moa-slate); display: block;">Clinic Retail Price</span>
                    <strong data-preview-price style="font: 700 26px/1.1 'Alegreya SC', serif; color: var(--moa-bronze);"></strong>
                </div>

                <dl style="display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px 14px; margin: 0 0 18px; padding: 14px; background: #fff; border: 1px solid #EBE4DC; border-radius: 10px; font-size: 12px;">
                    <div>
                        <dt style="color: var(--moa-slate); font-size: 11px; margin-bottom: 2px;">Category</dt>
                        <dd data-preview-category style="margin: 0; font-weight: 600;"></dd>
                    </div>
                    <div>
                        <dt style="color: var(--moa-slate); font-size: 11px; margin-bottom: 2px;">Material</dt>
                        <dd data-preview-material style="margin: 0; font-weight: 600;"></dd>
                    </div>
                    <div>
                        <dt style="color: var(--moa-slate); font-size: 11px; margin-bottom: 2px;">Color / Finish</dt>
                        <dd data-preview-color style="margin: 0; font-weight: 600;"></dd>
                    </div>
                    <div>
                        <dt style="color: var(--moa-slate); font-size: 11px; margin-bottom: 2px;">Fit / Style</dt>
                        <dd data-preview-gender style="margin: 0; font-weight: 600;"></dd>
                    </div>
                    <div style="grid-column: 1 / -1; border-top: 1px solid #F1ECE4; padding-top: 8px;">
                        <dt style="color: var(--moa-slate); font-size: 11px; margin-bottom: 2px;">Frame Dimensions (Lens – Bridge – Temple)</dt>
                        <dd data-preview-dimensions style="margin: 0; font-weight: 600;"></dd>
                    </div>
                </dl>

                <p style="font-size: 12px; color: var(--moa-slate); line-height: 1.5; margin: 0 0 18px;">
                    <i class="bx bx-store-alt" style="vertical-align: -1px; margin-right: 4px;" aria-hidden="true"></i>
                    Available for viewing and in-person fitting at M.O.A Optical Clinic.
                </p>

                <div style="display: flex; justify-content: flex-end;">
                    <button class="button button-teal button-small" type="button" data-close-frame-preview>Close preview</button>
                </div>
            </div>
        </div>
    </section>
</div>
@endpush

@push('scripts')
<script>
    (() => {
        const modal = document.querySelector('[data-frame-preview-modal]');
        if (!modal) return;

        const stockStyles = {
            in: { background: 'rgba(100, 188, 180, 0.2)', color: '#164e63' },
            low: { background: 'rgba(240, 186, 127, 0.25)', color: '#7A5530' },
            out: { background: 'rgba(180, 75, 75, 0.14)', color: '#8a2b2b' },
        };

        const els = {
            image: modal.querySelector('[data-preview-image]'),
            shape: modal.querySelector('[data-preview-shape]'),
            stock: modal.querySelector('[data-preview-stock]'),
            brand: modal.querySelector('[data-preview-brand]'),
            model: modal.querySelector('[data-preview-model]'),
            price: modal.querySelector('[data-preview-price]'),
            category: modal.querySelector('[data-preview-category]'),
            material: modal.querySelector('[data-preview-material]'),
            color: modal.querySelector('[data-preview-color]'),
            gender: modal.querySelector('[data-preview-gender]'),
            dimensions: modal.querySelector('[data-preview-dimensions]'),
        };

        let lastTrigger = null;

        const openPreview = (trigger) => {
            const raw = trigger.getAttribute('data-frame');
            if (!raw) return;

            let frame;
            try {
                frame = JSON.parse(raw);
            } catch {
                return;
            }

            lastTrigger = trigger;
            els.image.src = frame.image_url || '/asset/img/prescription.png';
            els.image.alt = `${frame.brand || ''} ${frame.model_name || ''}`.trim() || 'Frame preview';
            els.shape.textContent = frame.shape || '';
            els.brand.textContent = frame.brand || '';
            els.model.textContent = frame.model_name || '';
            els.price.textContent = frame.price || '';
            els.category.textContent = frame.category || '';
            els.material.textContent = frame.material || '';
            els.color.textContent = frame.color || '';
            els.gender.textContent = frame.gender || '';
            els.dimensions.textContent = `${frame.eye_size || ''} · ${frame.bridge_size || ''} · ${frame.temple_length || ''} (${frame.dimensions || ''})`;

            const tone = stockStyles[frame.stock_tone] || stockStyles.in;
            els.stock.textContent = frame.stock_label || '';
            els.stock.style.background = tone.background;
            els.stock.style.color = tone.color;

            modal.hidden = false;
            document.body.classList.add('modal-open');
            modal.querySelector('[data-close-frame-preview]')?.focus();
        };

        const closePreview = () => {
            modal.hidden = true;
            document.body.classList.remove('modal-open');
            lastTrigger?.focus();
            lastTrigger = null;
        };

        document.querySelectorAll('[data-open-frame-preview]').forEach((trigger) => {
            trigger.addEventListener('click', () => openPreview(trigger));
        });

        modal.querySelectorAll('[data-close-frame-preview]').forEach((btn) => {
            btn.addEventListener('click', closePreview);
        });

        modal.addEventListener('click', (event) => {
            if (event.target === modal) closePreview();
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !modal.hidden) closePreview();
        });
    })();
</script>
@endpush
@endsection
