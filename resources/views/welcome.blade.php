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
                    <a href="{{ route('patient.eyewear', [], false) }}">Catalog</a>
                    <a href="{{ route('patient.care-services', [], false) }}">Services</a>
                    <a href="#about">Our story</a>
                </nav>
                <div class="header-actions">
                    @auth
                        <a class="text-button"
                            href="{{ auth()->user()->isStaff() ? route('admin.dashboard', [], false) : route('dashboard', [], false) }}">{{ auth()->user()->isStaff() ? 'Dashboard' : 'My Account' }}</a>
                        @if(auth()->user()->isStaff())
                            <a class="button button-teal button-small"
                                href="{{ route('admin.appointments.index', [], false) }}">Manage appointments
                                <span>↗</span></a>
                        @else
                            <a class="button button-teal button-small"
                                href="{{ route('dashboard', [], false) }}">Go to Patient Portal
                                <span>↗</span></a>
                        @endif
                    @else
                        <button class="text-button" data-open-auth>Log in</button>
                        <a class="button button-teal button-small"
                            href="{{ route('register', [], false) }}">Book an appointment
                            <span>↗</span></a>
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

        </main>
        <footer><a class="brand"
                href="{{ auth()->check() ? (auth()->user()->isStaff() ? route('admin.dashboard', [], false) : '#home') : '#home' }}"><span
                    class="brand-mark"><i></i><i></i></span><span>M.O.A</span></a><span>© {{ date('Y') }} M.O.A Optical
                Clinic. See beautifully.</span><span>COA · Quezon City</span></footer>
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
                <p class="form-foot">New to M.O.A? <a class="auth-link" href="{{ route('register', [], false) }}">Create an account</a></p>
            </div>
        </div>
    </div>
    @if(auth()->check() && !auth()->user()->isStaff())@include('partials.patient-logout', ['bindMenu' => false])@endif
</body>

</html>