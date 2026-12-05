@php
    $selectedServiceId = (string) old('service_id', request('service_id'));
    $selectedService = $services->firstWhere('id', (int) $selectedServiceId) ?? $services->first();
@endphp
<style>
    .service-picker { position: relative; font-weight: 400; }
    .service-picker-trigger {
        width: 100%; display: flex; align-items: center; justify-content: space-between; gap: 10px;
        padding: 10px 12px; border: 1px solid #D5CBC0; border-radius: 8px;
        background: #fff; color: var(--ink, #1b1b1b); font-size: 14px; font-weight: 500;
        text-align: left; cursor: pointer; box-sizing: border-box;
        transition: border-color 0.15s ease, box-shadow 0.15s ease;
    }
    .service-picker-trigger:hover { border-color: #9f652c; }
    .service-picker-trigger[aria-expanded="true"] {
        border-color: #031273; box-shadow: 0 0 0 3px rgba(3, 18, 115, 0.12);
    }
    .service-picker-menu {
        position: absolute; left: 0; right: 0; top: calc(100% + 6px); z-index: 40;
        background: #fff; border: 1px solid #D5CBC0; border-radius: 12px;
        box-shadow: 0 14px 36px rgba(18, 26, 46, 0.16); overflow: hidden;
        display: grid; grid-template-columns: minmax(0, 1.15fr) minmax(240px, 0.95fr);
    }
    .service-picker-menu[hidden] { display: none; }
    .service-picker-list {
        max-height: 300px; overflow-y: auto; padding: 6px;
        border-right: 1px solid #EFEAE3; display: flex; flex-direction: column; gap: 2px;
    }
    .service-picker-option {
        width: 100%; border: 0; background: transparent; border-radius: 8px;
        padding: 9px 11px; text-align: left; cursor: pointer;
        display: flex; align-items: center; justify-content: space-between; gap: 10px;
        color: var(--ink, #1b1b1b); transition: background 0.12s ease, color 0.12s ease;
    }
    .service-picker-option:hover,
    .service-picker-option:focus-visible,
    .service-picker-option.is-hovered {
        background: #EEF3FF; color: #031273; outline: none;
    }
    .service-picker-option.is-selected {
        background: #031273; color: #fff;
    }
    .service-picker-option.is-selected small { color: rgba(255,255,255,0.82); }
    .service-picker-option-title { display: block; font-size: 13px; font-weight: 600; line-height: 1.3; }
    .service-picker-option-meta { display: block; font-size: 11px; color: #6e655c; margin-top: 2px; }
    .service-picker-detail {
        background: #FAF7F2; padding: 16px; display: flex; flex-direction: column; justify-content: space-between; gap: 12px;
    }
    .service-picker-detail-badges {
        display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 8px;
    }
    .service-picker-badge {
        font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px;
        padding: 3px 8px; border-radius: 999px; background: rgba(159, 101, 44, 0.14); color: var(--moa-bronze, #9f652c);
    }
    .service-picker-badge-teal {
        background: rgba(100, 188, 180, 0.2); color: #164e63;
    }
    .service-picker-detail h4 {
        margin: 0 0 8px; font-size: 16px; line-height: 1.25; color: #031273; font-family: 'Alegreya SC', serif;
    }
    .service-picker-detail p {
        margin: 0; font-size: 12.5px; line-height: 1.55; color: #4f473f;
    }
    .service-picker-selected-note {
        margin: 6px 0 0; padding: 8px 11px; background: #FAF7F2; border: 1px solid #EAE2D7;
        border-radius: 8px; font-size: 12px; line-height: 1.45; color: #5c5349; font-weight: 400;
    }
    @media (max-width: 720px) {
        .service-picker-menu { grid-template-columns: 1fr; }
        .service-picker-list { border-right: 0; border-bottom: 1px solid #EFEAE3; max-height: 220px; }
    }
</style>

<div style="display: flex; flex-direction: column; gap: 5px; font-weight: 600; font-size: 13px;">
    <label for="service_picker_trigger"><span class="required">Optical Service</span></label>
    <div class="service-picker" data-service-picker>
        <input type="hidden" name="service_id" id="service_select" value="{{ $selectedService?->id }}" required>
        <button
            type="button"
            id="service_picker_trigger"
            class="service-picker-trigger"
            aria-haspopup="listbox"
            aria-expanded="false"
            aria-controls="service_picker_listbox"
            data-service-trigger>
            <span data-service-trigger-label>
                @if($selectedService)
                    {{ $selectedService->name }} — ₱{{ number_format($selectedService->fee, 2) }}
                @else
                    -- Select an Optical Service --
                @endif
            </span>
            <i class="bx bx-chevron-down" aria-hidden="true" style="font-size: 18px; color: #6e655c; flex-shrink: 0;"></i>
        </button>

        <div class="service-picker-menu" data-service-menu hidden>
            <div class="service-picker-list" id="service_picker_listbox" role="listbox" aria-label="Optical Services">
                @forelse($services as $svc)
                    @php
                        $isSelected = $selectedService && (int) $selectedService->id === (int) $svc->id;
                        $svcDesc = $svc->description ?: 'Specialized optical care delivered by our certified optometrists and clinical team.';
                        $svcLabel = "{$svc->name} — ₱" . number_format($svc->fee, 2);
                    @endphp
                    <button
                        type="button"
                        role="option"
                        aria-selected="{{ $isSelected ? 'true' : 'false' }}"
                        class="service-picker-option {{ $isSelected ? 'is-selected' : '' }}"
                        data-service-option
                        data-id="{{ $svc->id }}"
                        data-name="{{ $svc->name }}"
                        data-category="{{ ucfirst($svc->category ?? 'clinical') }}"
                        data-fee="₱{{ number_format($svc->fee, 2) }}"
                        data-description="{{ $svcDesc }}"
                        data-label="{{ $svcLabel }}">
                        <span>
                            <span class="service-picker-option-title">{{ $svc->name }}</span>
                            <span class="service-picker-option-meta">₱{{ number_format($svc->fee, 2) }}</span>
                        </span>
                        <i class="bx {{ $isSelected ? 'bx-check' : 'bx-info-circle' }}" aria-hidden="true" style="font-size: 15px; opacity: {{ $isSelected ? '1' : '0.45' }}; flex-shrink: 0;"></i>
                    </button>
                @empty
                    <div style="padding: 12px; font-size: 12px; color: #6e655c;">No active optical services available.</div>
                @endforelse
            </div>

            <aside class="service-picker-detail" aria-live="polite" data-service-detail>
                <div>
                    <div class="service-picker-detail-badges">
                        <span class="service-picker-badge" data-detail-category>{{ ucfirst($selectedService->category ?? 'clinical') }}</span>
                        <span class="service-picker-badge service-picker-badge-teal" data-detail-fee>₱{{ number_format($selectedService?->fee ?? 0, 2) }}</span>
                    </div>
                    <h4 data-detail-name>{{ $selectedService?->name ?? 'Select a service' }}</h4>
                    <p data-detail-description>{{ $selectedService?->description ?: 'Hover over any service to read what it offers and its consultation details.' }}</p>
                </div>
                <div style="font-size: 11px; color: #7a7064; border-top: 1px solid #EAE2D7; padding-top: 8px; display: flex; align-items: center; gap: 5px;">
                    <i class="bx bx-mouse-alt" aria-hidden="true"></i>
                    <span>Hover to preview · Click to select</span>
                </div>
            </aside>
        </div>
    </div>
    @if($selectedService)
        <p class="service-picker-selected-note" data-selected-service-note>
            <strong>About this service:</strong>
            <span data-selected-service-desc>{{ $selectedService->description ?: 'Specialized optical care delivered by our certified optometrists and clinical team.' }}</span>
        </p>
    @endif
</div>
