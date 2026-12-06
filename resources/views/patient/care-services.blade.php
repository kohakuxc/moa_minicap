@extends('patient.layout')

@section('title', 'Care Services')

@section('content')
<div class="patient-page-head">
    <div>
        <h1>Care that sees the <em>whole picture.</em></h1>
        <p>Thoughtful examinations and practical guidance, shaped around your eyes and your everyday life.</p>
    </div>
</div>

@php
    $isPatient = auth()->check() && !auth()->user()->isStaff();
    $isStaff = auth()->check() && auth()->user()->isStaff();
    $resolvedConsultationFee = $consultationFee ?? \App\Models\ClinicSetting::consultationFee();
@endphp

<div style="margin-bottom: 24px; padding: 16px 20px; background: #FAF7F2; border: 1px solid #E5DCCF; border-radius: 12px; display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 12px;">
    <div>
        <div style="font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.6px; color: var(--moa-bronze);">Doctor / Consultation Fee</div>
        <div style="font-size: 14px; color: #4f473f; margin-top: 3px;">No separate service fee is charged for the individual clinical procedures listed below. One standard consultation fee applies per visit.</div>
    </div>
    <div style="font-family: 'Alegreya SC', serif; font-size: 22px; font-weight: 700; color: #031273; white-space: nowrap;">
        ₱{{ number_format($resolvedConsultationFee, 2) }} <span style="font-family: inherit; font-size: 13px; font-weight: 500; color: #6e655c;">/ visit</span>
    </div>
</div>

<div class="service-page-list">
    @forelse($services as $index => $service)
        <article>
            <span>{{ sprintf('%02d', $index + 1) }}</span>
            <div>
                <h2>{{ $service->name }}</h2>
                <p>{{ $service->description ?? 'Specialized optical care delivered by our certified optometrists and clinical team.' }}</p>
            </div>
            @if($isStaff)
                <a class="text-link" href="{{ route('admin.appointments.index', [], false) }}">
                    Manage appointments
                </a>
            @else
                <a class="text-link" href="{{ $isPatient ? route('patient.appointments.create', ['service_id' => $service->id], false) : route('register', [], false) }}">
                    Book this service
                </a>
            @endif
        </article>
    @empty
        @php
            $emptyBookingUrl = $isStaff ? route('admin.appointments.index', [], false) : ($isPatient ? route('patient.appointments.create', [], false) : route('register', [], false));
            $fallbackServices = [
                ['name' => 'Pediatric, Strabismus & Vision Therapy', 'description' => 'Eye checkups for children, evaluation of crossed or misaligned eyes (strabismus), eye teaming tests, and guided vision therapy exercises.'],
                ['name' => 'Myopia Control', 'description' => 'Specialized nearsightedness care for children and young adults to help slow down prescription increases through regular monitoring and tailored lens options.'],
                ['name' => 'Scleral & Corneal GP Contact Lenses', 'description' => 'Custom-fitted specialty hard (rigid gas-permeable) and scleral contact lenses designed for keratoconus, high astigmatism, and irregular corneas.'],
                ['name' => 'Low Vision', 'description' => 'Practical vision assessment and personalized recommendations for magnifiers, telescopes, and assistive tools to help make daily reading and tasks easier.'],
                ['name' => 'Prosthetic/Artificial Eye', 'description' => 'Consultation, custom fitting, professional polishing, and eye socket health checkups for ocular prosthetics (artificial eyes).'],
                ['name' => 'Color Vision', 'description' => 'Detailed testing for color vision deficiency (color blindness), including screenings required for school, licensing, or employment.'],
                ['name' => 'Depth Perception', 'description' => 'Binocular 3D depth perception (stereopsis) testing for visual comfort, clinical evaluation, and workplace or licensing clearance.'],
                ['name' => 'Sports Vision', 'description' => 'Vision evaluation and training focused on tracking moving targets, hand-eye coordination, contrast sensitivity, and reaction speed for athletes.'],
            ];
        @endphp
        @foreach($fallbackServices as $idx => $fallback)
            <article>
                <span>{{ sprintf('%02d', $idx + 1) }}</span>
                <div>
                    <h2>{{ $fallback['name'] }}</h2>
                    <p>{{ $fallback['description'] }}</p>
                </div>
                <a class="text-link" href="{{ $emptyBookingUrl }}">{{ $isStaff ? 'Manage appointments' : 'Book this service' }}</a>
            </article>
        @endforeach
    @endforelse
</div>
@endsection
