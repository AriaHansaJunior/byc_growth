@extends('layouts.app')

@section('title', 'Admin Session Active — BYC GROWTH')
@section('no-header', true)
@section('no-footer', true)

@section('content')
<div class="auth-shell" style="padding: 24px 16px;">
    <div class="auth-card auth-card--admin" style="max-width: 500px; text-align: center;">
        {{-- Brand Logo --}}
        <div class="auth-header" style="margin-bottom: 18px;">
            <div class="auth-brand-wrap" style="margin-bottom: 14px;">
                <x-brand :compact="true" />
            </div>

            <div style="display: inline-flex; align-items: center; gap: 6px; padding: 5px 12px; border-radius: 999px; background: #fdf0ee; color: var(--red, #b91c1c); border: 1px solid rgba(185, 28, 28, 0.25); font-size: 11.5px; font-weight: 700; letter-spacing: 0.06em; text-transform: uppercase; margin-bottom: 12px;">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
                    <line x1="12" y1="8" x2="12" y2="12"/>
                    <line x1="12" y1="16" x2="12.01" y2="16"/>
                </svg>
                <span>Access Denied &bull; 403</span>
            </div>

            <h1 style="font-family: 'Manrope', sans-serif; font-size: 24px; font-weight: 800; color: var(--ink); margin: 0 0 8px;">
                Admin Session Active
            </h1>
            <p style="margin: 0; font-size: 14px; color: var(--muted); line-height: 1.6;">
                You cannot open user website pages while signed in to the Admin Portal. Please sign out of your administrator account first so your admin session does not carry over to the user site.
            </p>
        </div>

        {{-- Active Admin Info Card --}}
        @if(!empty($admin))
            <div style="display: flex; align-items: center; gap: 12px; padding: 12px 14px; border-radius: 12px; background: var(--cream, #f6f4ee); border: 1px solid var(--line, #e2ded5); text-align: left; margin-bottom: 22px;">
                <div style="width: 38px; height: 38px; border-radius: 50%; background: var(--forest, #224229); color: #ffffff; display: flex; align-items: center; justify-content: center; font-weight: 800; font-size: 15px; flex-shrink: 0;">
                    {{ strtoupper(substr($admin->username ?? $admin->name ?? 'A', 0, 1)) }}
                </div>
                <div style="min-width: 0; flex: 1;">
                    <div style="font-size: 13.5px; font-weight: 700; color: var(--ink); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                        {{ $admin->username ?? $admin->name }}
                    </div>
                    <div style="font-size: 12px; color: var(--muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                        {{ $admin->email }}
                    </div>
                </div>
                <span style="padding: 3px 9px; border-radius: 999px; background: rgba(34, 66, 41, 0.1); color: var(--forest, #224229); font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; flex-shrink: 0;">
                    {{ $admin->isSuperAdmin() ? 'Super Admin' : 'Admin' }}
                </span>
            </div>
        @endif

        {{-- Actions --}}
        <div style="display: flex; flex-direction: column; gap: 10px;">
            <a href="{{ route('admin.dashboard') }}" class="button button-primary" style="width: 100%; justify-content: center;">
                Return to Admin Dashboard
            </a>

            <form method="POST" action="{{ route('admin.logout') }}" style="margin: 0; width: 100%;">
                @csrf
                <input type="hidden" name="redirect" value="{{ !empty($intendedPath) ? $intendedPath : '/' }}">
                <button type="submit" class="button button-danger" style="width: 100%; justify-content: center;">
                    Sign Out &amp; Continue to User Site
                </button>
            </form>
        </div>
    </div>
</div>
@endsection
