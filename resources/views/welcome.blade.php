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
    <link rel="stylesheet" href="/app.css?v={{ @filemtime(public_path('app.css')) ?: '1' }}">
    <link href="https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css" rel="stylesheet">
    <script type="module" src="/app.js?v={{ @filemtime(public_path('app.js')) ?: '1' }}" defer></script>
</head>

<body>
    <div class="app-shell" id="home">
        @if(auth()->check() && !auth()->user()->isStaff())
            @include('partials.patient-topbar')
        @else
            <div class="site-header">
                <a class="brand"
                    href="{{ auth()->check() ? (auth()->user()->isStaff() ? auth()->user()->staffHomeRoute() : '#home') : '#home' }}"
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
                            href="{{ auth()->user()->staffHomeRoute() }}">{{ auth()->user()->isStaff() ? 'Dashboard' : 'My Account' }}</a>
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
                        <button class="text-button" type="button" data-open-auth="login">Log in</button>
                        <a class="button button-teal button-small"
                            href="{{ route('register', [], false) }}" data-open-auth="register">Book an appointment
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
                    <h1><em>Your Vision and<br>Eye Care Specialist</em></h1>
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
                href="{{ auth()->check() ? (auth()->user()->isStaff() ? auth()->user()->staffHomeRoute() : '#home') : '#home' }}"><span
                    class="brand-mark"><i></i><i></i></span><span>M.O.A</span></a><span>© {{ date('Y') }} M.O.A Optical
                Clinic. See beautifully.</span><span>Luzon Branch · 186 Area 1-A Luzon Ave., Matandang Balara, Quezon City · Tel: 09088744854</span></footer>
    </div>

    @php
        $turnstileService = app(\App\Services\TurnstileService::class);
        $turnstileEnabled = $turnstileService->isEnabled();
        $turnstileSiteKey = $turnstileService->siteKey();
        $viewErrors = $errors ?? new \Illuminate\Support\ViewErrorBag();
        $registerSessionError = $viewErrors->first('duplicate_account') ?: $viewErrors->first('rate_limit') ?: $viewErrors->first('email');
        $hasDuplicateAccountError = $viewErrors->has('duplicate_account');
        $sessionReplacedNotice = session('session_replaced_notice') ?: (request()->boolean('session_replaced') ? \App\Http\Middleware\EnforceSingleSession::DISPLACED_MESSAGE : null);
    @endphp
    <div class="modal-backdrop" data-modal="auth" hidden>
        <div class="modal auth-modal" data-auth-active="login">
            <button class="modal-close" type="button" data-close-modal aria-label="Close authentication dialog">×</button>

            <div class="auth-view" data-auth-view="login">
                <div class="modal-kicker">PATIENT LOGIN</div>
                <h2>Your vision<br>is also <br>our mission.</h2>
                <p class="modal-intro">Ready for your next appointment?</p>
                <div class="auth-form-note" data-session-replaced-banner role="alert" @if(!$sessionReplacedNotice) hidden @endif style="margin: 12px 0; padding: 11px 13px; border: 1px solid #d59b8d; border-radius: 8px; background: #fff6f4; color: #7a2d23; font-size: 13px;">
                    <i class="bx bx-info-circle"></i> {{ $sessionReplacedNotice }}
                </div>
                <form data-auth-form="login">
                    <input type="hidden" name="login_portal" value="patient">
                    <input type="email" name="email" autocomplete="email" required placeholder="Email address">
                    <div class="password-field">
                        <input type="password" name="password" autocomplete="current-password" required placeholder="Password">
                        <button type="button" class="password-toggle password-toggle-icon" data-password-toggle aria-label="Show password" aria-pressed="false">
                            <i class="bx bx-eye-closed" aria-hidden="true"></i>
                        </button>
                    </div>
                    <p class="auth-error" data-auth-error="login" role="alert" hidden></p>
                    <button type="submit" class="button button-teal">Log in</button>
                </form>
                <button type="button" class="auth-staff-btn" data-open-staff-login>Staff only</button>
                <p class="form-foot"><button type="button" class="auth-link" data-auth-switch="forgot">Forgot your password?</button></p>
                <p class="form-foot">New to M.O.A? <button type="button" class="auth-link" data-auth-switch="register">Create an account</button></p>
            </div>

            <div class="auth-view" data-auth-view="register" hidden>
                <div class="modal-kicker">CREATE ACCOUNT</div>
                <h2>Step into clearer vision</h2>
                <p class="modal-intro">Set up secure access to appointments, prescriptions, and your care history.</p>

                <div class="auth-form-note" data-auth-banner="register" role="alert" @if(!$registerSessionError) hidden @endif style="margin: 14px 0 0; padding: 12px 14px; border: 1px solid #d59b8d; border-radius: 8px; background: #fff6f4; color: #7a2d23;">
                    <span data-auth-banner-text="register">{{ $registerSessionError }}</span>
                    <div data-auth-banner-actions="register" @if(!$hasDuplicateAccountError) hidden @endif style="margin-top: 8px; display: flex; gap: 14px; flex-wrap: wrap;">
                        <button type="button" class="auth-link" data-auth-switch="forgot" style="color: #7a2d23; font-weight: 600;">Reset your password</button>
                        <button type="button" class="auth-link" data-auth-switch="login" style="color: #1b2b73; font-weight: 600;">Sign in instead</button>
                    </div>
                </div>

                <form class="auth-flow-form" data-auth-form="register" data-password-form novalidate>
                    <label>Full name<span class="required"></span>
                        <input type="text" name="name" autocomplete="name" required placeholder="e.g. Juan Dela Cruz">
                    </label>
                    <label>Date of birth<span class="required"></span>
                        <input type="date" name="date_of_birth" max="{{ now()->subDay()->toDateString() }}" min="1900-01-01" autocomplete="bday" required>
                    </label>
                    <label>Email address<span class="required"></span>
                        <input type="email" name="email" autocomplete="email" required placeholder="you@example.com">
                    </label>
                    <label>Mobile number<span class="required"></span>
                        <input type="tel" name="phone" inputmode="numeric" minlength="11" maxlength="11" pattern="\d{11}" autocomplete="tel" placeholder="09171234567" data-phone-11 required>
                    </label>
                    <label>Password<span class="required"></span>
                        <span class="password-field">
                            <input type="password" name="password" autocomplete="new-password" required data-password placeholder="Create a password">
                            <button type="button" class="password-toggle password-toggle-icon" data-password-toggle aria-label="Show password" aria-pressed="false">
                                <i class="bx bx-eye-closed" aria-hidden="true"></i>
                            </button>
                        </span>
                    </label>
                    <label>Confirm password<span class="required"></span>
                        <span class="password-field">
                            <input type="password" name="password_confirmation" autocomplete="new-password" required data-password-confirm placeholder="Re-enter your password">
                            <button type="button" class="password-toggle password-toggle-icon" data-password-toggle aria-label="Show password" aria-pressed="false">
                                <i class="bx bx-eye-closed" aria-hidden="true"></i>
                            </button>
                        </span>
                    </label>
                    <div class="password-strength" data-password-strength aria-live="polite"><span>Password must include:</span>
                        <ul>
                            <li data-rule="length">8 characters</li>
                            <li data-rule="uppercase">1 uppercase letter</li>
                            <li data-rule="number">1 number</li>
                            <li data-rule="special">1 special character</li>
                        </ul>
                    </div>
                    <label class="terms-field">
                        <input type="checkbox" name="terms" value="1" data-guard-label="Terms of Service &amp; Data Privacy Policy" required>
                        <span>I agree to the <a href="#terms">Terms of Service</a> and <a href="#privacy">Data Privacy Policy</a>.</span>
                    </label>

                    @if(!empty($turnstileEnabled) && !empty($turnstileSiteKey))
                        <div class="turnstile-wrap">
                            <div class="cf-turnstile" data-sitekey="{{ $turnstileSiteKey }}"></div>
                        </div>
                    @endif

                    <p class="auth-error" data-auth-error="register" role="alert" hidden></p>
                    <p class="auth-form-note" data-auth-duplicate-note="register" hidden>
                        That email or mobile number may already be registered. Check your details,
                        <button type="button" class="auth-link" data-auth-switch="forgot">reset your password</button>, or
                        <button type="button" class="auth-link" data-auth-switch="login">sign in instead</button>.
                    </p>
                    <button type="submit" class="button button-teal auth-submit">Continue to verification</button>
                </form>
                <p class="form-foot" style="margin-top: 18px;">Already have an account? <button type="button" class="auth-link" data-auth-switch="login">Log in</button></p>
            </div>

            <div class="auth-view" data-auth-view="forgot" hidden>
                <div class="modal-kicker">PASSWORD RESET</div>
                <h2>Reset your <em>password.</em></h2>
                <p class="modal-intro">Enter your email and we will send reset instructions if an account exists.</p>
                <p class="portal-feedback" data-auth-success="forgot" role="status" hidden style="margin: 14px 0 0;"></p>
                <form class="auth-flow-form" data-auth-form="forgot">
                    <label>Email address<span class="required"></span>
                        <input type="email" name="email" autocomplete="email" required placeholder="Email address">
                    </label>
                    <p class="auth-error" data-auth-error="forgot" role="alert" hidden></p>
                    <button type="submit" class="button button-teal auth-submit">Send reset link</button>
                </form>
                <p class="form-foot" style="margin-top: 18px;"><button type="button" class="auth-link" data-auth-switch="login">Return to login</button></p>
            </div>
        </div>
    </div>

    <div class="modal-backdrop" data-modal="staff-auth" hidden>
        <div class="modal auth-modal staff-auth-modal">
            <button class="modal-close" type="button" data-close-modal aria-label="Close staff login dialog">×</button>
            <div class="modal-kicker">CLINIC STAFF ONLY</div>
            <h2>Staff Portal</h2>
            <p class="modal-intro">Authorized optometrists, receptionists, and administrators only.</p>
            <div class="auth-form-note" data-session-replaced-banner role="alert" @if(!$sessionReplacedNotice) hidden @endif style="margin: 12px 0; padding: 11px 13px; border: 1px solid #d59b8d; border-radius: 8px; background: #fff6f4; color: #7a2d23; font-size: 13px;">
                <i class="bx bx-info-circle"></i> {{ $sessionReplacedNotice }}
            </div>
            <form data-auth-form="staff-login">
                <input type="hidden" name="login_portal" value="staff">
                <input type="email" name="email" autocomplete="email" required placeholder="Staff email address">
                <div class="password-field">
                    <input type="password" name="password" autocomplete="current-password" required placeholder="Password">
                    <button type="button" class="password-toggle password-toggle-icon" data-password-toggle aria-label="Show password" aria-pressed="false">
                        <i class="bx bx-eye-closed" aria-hidden="true"></i>
                    </button>
                </div>
                <p class="auth-error" data-auth-error="staff-login" role="alert" hidden></p>
                <button type="submit" class="button button-teal">Log in as Staff</button>
            </form>
            <p class="form-foot"><button type="button" class="auth-link" data-staff-to-auth="forgot">Forgot your password?</button></p>
            <p class="form-foot">Are you a patient? <button type="button" class="auth-link" data-staff-to-auth="login">Back to patient log in</button></p>
        </div>
    </div>
    @include('partials.form-guard-modals')
    @include('partials.single-session-guard')
    @if(!empty($turnstileEnabled) && !empty($turnstileSiteKey))
        <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
    @endif
    @if(auth()->check() && !auth()->user()->isStaff())@include('partials.patient-logout', ['bindMenu' => false])@endif
</body>

</html>