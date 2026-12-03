<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>M.O.A — Precision vision, signature style</title>
    @include('partials.favicon')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Alegreya SC&display=swap"
        rel="stylesheet">
    <link rel="stylesheet" href="/app.css">
    <link href="https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css" rel="stylesheet">
    <script type="module" src="/app.js" defer></script>
</head>

<body>
    <div class="app-shell" id="home">
        @if(auth()->check() && !auth()->user()->isStaff())
            @include('partials.patient-topbar')
        @else
            <div class="site-header">
                <a class="brand"
                    href="{{ auth()->check() ? (auth()->user()->isStaff() ? route('admin.dashboard', [], false) : '#home') : '#home' }}"
                    aria-label="M.O.A home">
                    <span class="brand-mark"><i></i><i></i></span>
                    <span>M.O.A</span>
                </a>
                <nav class="main-nav" id="main-navigation" aria-label="Main navigation">
                    <a class="active" href="#home">Home</a>
                    <a href="#catalog">Catalog</a>
                    <a href="#services">Services</a>
                    <a href="#about">Our story</a>
                </nav>
                <div class="header-actions">
                    @auth
                        <a class="text-button"
                            href="{{ auth()->user()->isStaff() ? route('admin.dashboard', [], false) : route('dashboard', [], false) }}">{{ auth()->user()->isStaff() ? 'Dashboard' : 'My Account' }}</a>
                        @if(auth()->user()->isStaff())
                            <button class="button button-teal button-small" data-open-booking>Book an appointment
                                <span>↗</span></button>
                        @else
                            <a class="button button-teal button-small"
                                href="{{ route('patient.appointments.create', [], false) }}">Book an appointment
                                <span>↗</span></a>
                        @endif
                    @else
                        <button class="text-button" data-open-auth>Log in</button>
                        <button class="button button-teal button-small" data-open-booking>Book an appointment
                            <span>↗</span></button>
                    @endauth
                </div>
                <button class="menu-button" type="button" data-menu-toggle aria-expanded="false"
                    aria-controls="main-navigation" aria-label="Open menu"><span class="menu-icon"
                        aria-hidden="true"><i></i><i></i><i></i></span></button>
            </div>
        @endif

        <main>
            <section class="hero">
                <div class="hero-copy">
                    <div class="eyebrow"><span class="eyebrow-line"></span> M.O.A Optical Clinic · Est. 2014</div>
                    <h1 font-style="italic">Your Vision and<br><em>Eye Care Specialist</em></h1>
                    <div class="hero-text"><span class="eyebrow-line"></span>See better, be more confident.</div>
                    <div class="hero-actions">
                        <a class="play-link" href="#mission-vission"><span class="play-icon">▶</span> Why M.O.A?</a>
                    </div>
                    <div class="hero-proof">
                        <div class="avatar-stack"><span>AM</span><span>JS</span><span>RK</span><b>+</b></div>
                        <div><strong>4.9 / 5</strong><small>Loved by 999+ patients</small></div>
                    </div>
                </div>
                <div class="hero-visual">
                    <div class="hero-orb"></div>
                    <div class="hero-image">
                        <img src="https://images.unsplash.com/photo-1574258495973-f010dfbb5371?auto=format&fit=crop&w=1000&q=85"
                            alt="Woman wearing stylish translucent glasses">
                    </div>
                    <div class="floating-card card-top"><span class="mini-icon">✦</span>
                        <div><b>Thoughtfully<br>selected</b><small>Frames starts at ₱1,500</small></div>
                    </div>
                    <div class="floating-card card-bottom"><span class="trend-line">↗</span>
                        <div><b>98%</b><small>Patient satisfaction</small></div>
                    </div>
                    <div class="circle-label">M.O.A<br><span>CLINIC</span></div>
                </div>
            </section>

            @php
                $socialLinks = [
                    [
                        'label' => 'Facebook',
                        'icon' => 'bx bxl-facebook-circle',
                        'url' => 'https://www.facebook.com/MOAopticalclinic',
                    ],
                    [
                        'label' => 'Instagram',
                        'icon' => 'bx bxl-instagram',
                        'url' => 'https://www.instagram.com/m.o.a.opticalclinic?utm_source=ig_web_button_share_sheet&gwpx=ZDNlZDc0MzIxNw==',
                    ],
                    [
                        'label' => 'TikTok',
                        'icon' => 'bx bxl-tiktok',
                        'url' => 'https://www.tiktok.com/@m.o.a.opticalclinic?_r=1&_t=ZS-9BoHxlUUDMz',
                    ],
                ];
            @endphp
            <section class="trusted-row social-plug-row" aria-label="Follow us on social media">
                <span>FOLLOW US</span>
                @foreach($socialLinks as $social)
                    <a class="social-plug-link" href="{{ $social['url'] }}" @if($social['url'] !== '#') target="_blank"
                    rel="noopener noreferrer" @endif>
                        <i class="{{ $social['icon'] }}" aria-hidden="true"></i>
                        <strong>{{ $social['label'] }}</strong>
                    </a>
                @endforeach
            </section>

            <section class="quote-section">
                
            </section>

            <section class="experience-section" id="mission-vission">
                <div class="experience-image"><img src="asset\img\doc_moa.jpg"
                        alt="Eye examination at M.O.A"></div>
                <div class="experience-copy">
                    <h2>Our <em>Vision</em></h2>
                    <p class="justified-text">A world without vision problem.</p>
                    <h2>Our <em>Mission</em></h2>
                    <p class="justified-text">M.O.A Optical Clinic is a top choice in optometric industry committed to provide excellent
                        customer service through efficient services of our dedicated, competent and God-fearing
                        managers, doctors, and staff.<br><br>We are committed to provide the best and affordable eye care
                        products and optometric services to the community being equipped with state of the art
                        equipments and technologies.</p>
                </div>
            </section>

            <section class="quote-section" id="about">
                <div class="quote-mark">“</div>
                <blockquote>M.O.A made eye care feel less clinical and a lot more <em>like me.</em></blockquote>
                <div class="quote-author"><span class="author-avatar">JM</span>
                    <div><strong>Johnmar Manalo</strong><small>M.O.A patient since 2019</small></div>
                </div>
            </section>

            <section class="experience-section" id="services">

            </section>

        </main>
        <footer><a class="brand"
                href="{{ auth()->check() ? (auth()->user()->isStaff() ? route('admin.dashboard', [], false) : '#home') : '#home' }}"><span
                    class="brand-mark"><i></i><i></i></span><span>M.O.A</span></a><span>© {{ date('Y') }} M.O.A Optical
                Clinic. See beautifully.</span><span>COA · Quezon City</span></footer>
    </div>

    <div class="modal-backdrop" data-modal="booking" hidden>
        <div class="modal booking-modal" role="dialog" aria-modal="true" aria-labelledby="booking-title">
            <button class="modal-close" data-close-modal>×</button>
            <div class="modal-kicker">M.O.A APPOINTMENTS</div>
            <h2 id="booking-title">Let’s find your<br><em>clearer day.</em></h2>
            <div class="stepper"><span class="step active">01 <b>Date</b></span><span class="step">02
                    <b>Care</b></span><span class="step">03 <b>Account</b></span></div>
            <form id="booking-form">
                <div class="booking-step active-step" data-step="1"><label>Choose your date and time</label>
                    @php($calendar = \App\Support\BookingRules::monthCalendar())
                    <p class="date-rules-note" style="font-size:12px;margin:0 0 10px;opacity:.75;">Appointments must be
                        booked at least {{ \App\Support\BookingRules::LEAD_DAYS }} days ahead, max
                        {{ \App\Support\BookingRules::DAILY_LIMIT }} per day. No clinic on Mondays &amp; Fridays;
                        closed on Nov 1–2, Dec 24–25, and Jan 1–2. Consultations are offered at 10:00 AM,
                        1:00 PM, and 3:00 PM.</p>
                    <div class="cal-shell" data-modal-calendar data-prev-month="{{ $calendar['prevMonth'] }}"
                        data-next-month="{{ $calendar['nextMonth'] }}">
                        <div class="cal-header">
                            <button type="button" class="cal-nav" data-modal-cal-prev {{ $calendar['canPrev'] ? '' : 'disabled' }} aria-label="Previous month">
                                <i class="bx bx-chevron-left"></i>
                            </button>
                            <h3 class="cal-title" data-modal-cal-title>{{ $calendar['monthLabel'] }}</h3>
                            <button type="button" class="cal-nav" data-modal-cal-next aria-label="Next month">
                                <i class="bx bx-chevron-right"></i>
                            </button>
                        </div>
                        <div class="cal-weekdays" aria-hidden="true">
                            <span>Sun</span><span>Mon</span><span>Tue</span><span>Wed</span><span>Thu</span><span>Fri</span><span>Sat</span>
                        </div>
                        <div class="cal-grid" data-modal-cal-grid role="group" aria-label="Choose an appointment date">
                            @foreach($calendar['days'] as $day)
                                <button type="button"
                                    class="cal-day {{ $day['in_month'] ? '' : 'outside' }} {{ $day['is_today'] ? 'is-today' : '' }} {{ $day['status'] === 'full' ? 'is-full' : '' }} {{ $day['available'] ? '' : 'unavailable' }}"
                                    data-day="{{ $day['date'] }}" data-reason="{{ $day['reason'] ?? '' }}"
                                    aria-label="{{ \Carbon\Carbon::parse($day['date'])->format('l, F j, Y') }}{{ $day['available'] ? '' : ' (Unavailable)' }}">
                                    <strong>{{ $day['day'] }}</strong>
                                    @if($day['is_today'])
                                        <small>Today</small>
                                    @elseif(!$day['in_month'])
                                        <small>{{ $day['month'] }}</small>
                                    @elseif($day['status'] === 'full')
                                        <small>Full</small>
                                    @elseif($day['status'] === 'closed')
                                        <small>Closed</small>
                                    @endif
                                </button>
                            @endforeach
                        </div>
                    </div>
                    <div class="cal-legend">
                        <span class="cal-legend-item"><i class="cal-swatch avail"></i> Open</span>
                        <span class="cal-legend-item"><i class="cal-swatch sel"></i> Selected</span>
                        <span class="cal-legend-item"><i class="cal-swatch unavail"></i> Unavailable / Closed</span>
                        <span class="cal-legend-item"><i class="cal-swatch full"></i> Fully Booked</span>
                    </div>
                    <p class="date-reason" data-date-reason role="alert" hidden></p>
                    <div class="times"><button type="button" class="time selected" data-time="10:00">10:00
                            AM</button><button type="button" class="time" data-time="13:00">1:00 PM</button><button
                            type="button" class="time" data-time="15:00">3:00 PM</button></div>
                </div>
                <div class="booking-step" data-step="2"><label>What can we help with?</label>
                    <div class="choice-grid"><button type="button" class="choice selected"
                            data-choice="Comprehensive eye exam"><b>◉</b><span><strong>Eye exam</strong><small>45 min ·
                                    PHP850</small></span></button><button type="button" class="choice"
                            data-choice="Special case examination"><b>✦</b><span><strong>Special case
                                    exam</strong><small>For specific concerns</small></span></button><button
                            type="button" class="choice" data-choice="Frame styling"><b>✧</b><span><strong>Frame
                                    styling</strong><small>30 min · Complimentary</small></span></button></div>
                </div>
                <div class="booking-step" data-step="3"><label>Create an account or log in to continue</label>
                    <p class="modal-intro">Your selected time will be checked again before the appointment is confirmed.
                    </p><label class="check-row"><input type="checkbox" required> I agree to receive appointment
                        reminders.</label>
                </div>
                <div class="form-actions"><button type="button" class="button button-quiet" data-prev
                        hidden>Back</button><button type="button" class="button button-teal" data-next>Continue</button>
                </div>
            </form>
            <div class="replace-panel" data-replace-panel hidden>
                <h3>One appointment per account</h3>
                <p data-replace-policy></p>
                <p class="replace-current"><strong>Your current appointment:</strong><br><span
                        data-replace-current></span></p>
                <label>Reason for cancelling your current appointment
                    <textarea rows="3" maxlength="500" data-replace-reason
                        placeholder="e.g. I need a different date"></textarea>
                </label>
                <label class="check-row"><input type="checkbox" data-replace-agree> I understand the policy and agree to
                    cancel my previous appointment to book this new one.</label>
                <p class="date-reason" data-replace-error role="alert" hidden></p>
                <div class="form-actions"><button type="button" class="button button-quiet" data-replace-keep>Keep my
                        current appointment</button><button type="button" class="button button-teal"
                        data-replace-confirm>Cancel previous &amp; book new</button></div>
            </div>
            <div class="booking-success" hidden>
                <div class="success-icon">✓</div>
                <h3>You’re all booked.</h3>
                <p>We’ll see you Tuesday, June 24 at 9:00 AM. A confirmation is on its way to your inbox.</p><button
                    class="button button-dark" data-close-modal>Done</button>
            </div>
        </div>
    </div>
    <div class="modal-backdrop" data-modal="auth" hidden>
        <div class="modal auth-modal">
            <button class="modal-close" data-close-modal aria-label="Close authentication dialog">×</button>
            <div class="auth-view" data-auth-view="login">
                <div class="modal-kicker">WELCOME BACK</div>
                <h2>Your vision<br>is also our mission.</h2>
                <p class="modal-intro">Ready for your next appointment?</p>
                <form data-auth-form="login">
                    <input type="email" name="email" required placeholder="Email address">
                    <input type="password" name="password" required placeholder="Password">
                    <p class="auth-error" data-auth-error="login" role="alert" hidden></p>
                    <button type="submit" class="button button-teal">Log in</button>
                </form>
                <p class="form-foot"><a class="auth-link" href="/forgot-password">Forgot your password?</a></p>
                <p class="form-foot">New to M.O.A? <a class="auth-link" href="/register">Create an account</a></p>
            </div>
            <div class="auth-view" data-auth-view="register" hidden>
                <div class="modal-kicker">JOIN OCULO</div>
                <h2>Make room for<br><em>clearer days.</em></h2>
                <p class="modal-intro">Create your patient account to manage appointments, prescriptions, and saved
                    frames.</p>
                <form data-auth-form="register">
                    <input type="text" name="name" required placeholder="Full name">
                    <input type="email" name="email" required placeholder="Email address">
                    <input type="tel" name="phone" required placeholder="Phone number">
                    <input type="password" name="password" required minlength="8"
                        placeholder="Password (8+ characters)">
                    <input type="password" name="password_confirmation" required minlength="8"
                        placeholder="Confirm password">
                    <p class="auth-error" data-auth-error="register" role="alert" hidden></p>
                    <button type="submit" class="button button-teal">Create account</button>
                </form>
                <p class="form-foot">Already have an account? <button type="button" class="auth-link"
                        data-auth-switch="login">Log in</button></p>
            </div>
        </div>
    </div>
    @if(auth()->check() && !auth()->user()->isStaff())@include('partials.patient-logout', ['bindMenu' => false])@endif
</body>

</html>