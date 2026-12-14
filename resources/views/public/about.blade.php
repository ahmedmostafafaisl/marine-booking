@extends('public.layout')

@section('title', $site->t('about.title') . ' — ' . $site->t('header.brand_name'))

@section('content')
    <div class="max-w-4xl mx-auto px-6 py-16">
        <h1 class="text-3xl font-semibold mb-6">{{ $site->t('about.title') }}</h1>
        <p class="text-slate-600 leading-relaxed mb-4">{{ $site->t('about.paragraph_1') }}</p>
        <p class="text-slate-600 leading-relaxed">{{ $site->t('about.paragraph_2') }}</p>
    </div>
@endsection
