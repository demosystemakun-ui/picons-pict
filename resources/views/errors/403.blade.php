<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>403 — Access Denied | PICONS PICT</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @keyframes piconsReveal {
            from {
                opacity: 0;
                transform: translateY(10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @keyframes accessSweep {
            0% {
                transform: translateX(-100%);
            }
            100% {
                transform: translateX(250%);
            }
        }

        .picons-enter {
            opacity: 0;
            animation: piconsReveal 0.48s cubic-bezier(0.22, 1, 0.36, 1) forwards;
        }

        .picons-enter-delay-1 {
            animation-delay: 0.08s;
        }

        .picons-enter-delay-2 {
            animation-delay: 0.16s;
        }

        .picons-sweep-bar {
            position: relative;
            overflow: hidden;
            height: 3px;
            background: #e2e8f0;
        }

        .picons-sweep-bar::after {
            content: "";
            position: absolute;
            top: 0;
            left: 0;
            width: 40%;
            height: 100%;
            background: linear-gradient(90deg, transparent, #0f172a, #334155, transparent);
            animation: accessSweep 1.3s cubic-bezier(0.22, 1, 0.36, 1) 0.15s forwards;
        }

        .picons-grid-bg {
            background-image:
                linear-gradient(to right, rgba(15, 23, 42, 0.03) 1px, transparent 1px),
                linear-gradient(to bottom, rgba(15, 23, 42, 0.03) 1px, transparent 1px);
            background-size: 28px 28px;
        }

        @media (prefers-reduced-motion: reduce) {
            .picons-enter,
            .picons-sweep-bar::after {
                animation: none !important;
                opacity: 1 !important;
                transform: none !important;
            }
        }
    </style>
</head>
<body class="min-h-screen bg-slate-50 picons-grid-bg text-slate-900 antialiased flex flex-col justify-between">
    <header class="border-b border-slate-200/90 bg-white/95 backdrop-blur-xs">
        <div class="mx-auto flex h-14 max-w-5xl items-center justify-between px-4 sm:px-6">
            <div class="flex items-center gap-2.5 text-sm font-semibold tracking-tight text-slate-800">
                <span class="inline-flex h-7 w-7 items-center justify-center rounded-md bg-slate-900 text-xs font-bold text-white">
                    P
                </span>
                <span>PICONS</span>
                <span class="text-slate-300">/</span>
                <span class="hidden sm:inline font-normal text-slate-500">PT Patimban International Car Terminal</span>
            </div>

            @if (request()->path() !== '/')
                <span class="font-mono text-xs text-slate-500 rounded bg-slate-100 px-2 py-1 border border-slate-200/70">
                    /{{ ltrim(request()->path(), '/') }}
                </span>
            @endif
        </div>
    </header>

    <main class="mx-auto flex w-full max-w-5xl flex-1 items-center px-4 py-10 sm:px-6">
        <div class="picons-enter w-full max-w-xl rounded-xl border border-slate-200 bg-white shadow-sm overflow-hidden">
            <div class="picons-sweep-bar"></div>

            <div class="p-6 sm:p-8">
                <div class="flex items-center justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <span class="font-mono text-2xl font-bold tracking-tight text-slate-900">403</span>
                        <span class="h-5 w-px bg-slate-200"></span>
                        <span class="rounded-full bg-amber-50 border border-amber-200/80 px-2.5 py-0.5 text-[11px] font-semibold uppercase tracking-wider text-amber-800">
                            Restricted Access
                        </span>
                    </div>
                </div>

                <h1 class="mt-4 text-lg font-semibold tracking-tight text-slate-900">
                    Your account does not have permission to access this page
                </h1>

                <p class="mt-2 text-sm leading-relaxed text-slate-600">
                    {{ $exception->getMessage() ?: 'Your current role is not authorized to view this module. Please contact a PICONS administrator if you believe you should have access for your operational duties.' }}
                </p>

                @auth
                    <dl class="picons-enter picons-enter-delay-1 mt-5 grid grid-cols-1 gap-3 rounded-lg border border-slate-200/80 bg-slate-50/80 p-3.5 text-xs sm:grid-cols-2">
                        <div>
                            <dt class="text-slate-400">User</dt>
                            <dd class="mt-0.5 font-medium text-slate-800 truncate">
                                {{ auth()->user()->name ?? auth()->user()->email }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-slate-400">Active Role</dt>
                            <dd class="mt-0.5 font-mono font-semibold text-slate-800">
                                @if (method_exists(auth()->user(), 'getRoleNames'))
                                    {{ auth()->user()->getRoleNames()->implode(', ') ?: 'No role assigned' }}
                                @else
                                    {{ auth()->user()->role ?? 'Not specified' }}
                                @endif
                            </dd>
                        </div>
                    </dl>
                @endauth

                <div class="picons-enter picons-enter-delay-2 mt-6 flex flex-wrap items-center gap-3 border-t border-slate-100 pt-5">
                    <a href="{{ url()->previous() !== url()->current() ? url()->previous() : url('/') }}"
                       class="inline-flex items-center justify-center rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 transition duration-150 hover:-translate-y-0.5 hover:bg-slate-50 active:translate-y-0">
                        Go Back
                    </a>

                    <a href="{{ url('/') }}"
                       class="inline-flex items-center justify-center rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white shadow-xs transition duration-150 hover:-translate-y-0.5 hover:bg-slate-800 active:translate-y-0">
                        PICONS Home
                    </a>
                </div>
            </div>
        </div>
    </main>

    <footer class="border-t border-slate-200/90 bg-white/95">
        <div class="mx-auto flex max-w-5xl items-center justify-between px-4 py-3.5 text-xs text-slate-400 sm:px-6">
            <span>PICONS — PICT Consumable Request</span>
            <span class="font-mono">HTTP 403</span>
        </div>
    </footer>
</body>
</html>
