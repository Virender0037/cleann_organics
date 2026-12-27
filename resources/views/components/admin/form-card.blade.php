@props(['title', 'action', 'method' => 'POST', 'enctype' => null])

@php
    $httpMethod = strtoupper($method);
    $allowed = \App\Support\AdminAccess::allowsUrl($action, $httpMethod);
    $formMethod = in_array($httpMethod, ['GET', 'POST']) ? $httpMethod : 'POST';
@endphp

<div class="card">
    <div class="card-header">
        <h5>{{ $title }}</h5>
    </div>

    <div class="card-body">
        <form action="{{ $action }}" method="{{ $formMethod }}" @if ($enctype) enctype="{{ $enctype }}" @endif>
            @csrf
            @if (! in_array($httpMethod, ['GET', 'POST']))
                @method($httpMethod)
            @endif

            <fieldset @disabled(! $allowed)>
            @unless ($allowed)<p class="alert alert-info" role="note">You can look at this, but your role cannot change it.</p>@endunless
            {{ $slot }}
            </fieldset>

            @if (isset($actions) && $allowed)
                <div class="text-end">
                    {{ $actions }}
                </div>
            @endif
        </form>
    </div>
</div>
