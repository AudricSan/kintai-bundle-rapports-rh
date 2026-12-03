@component('layouts.app', ['titre' => __('rapports_rh.show_'.$rapport->type)])
    <h1>{{ __('rapports_rh.show_'.$rapport->type) }} : {{ $rapport->employee_name }}</h1>

    @if (session('statut'))
        <p role="status">{{ session('statut') }}</p>
    @endif

    <dl>
        <dt>{{ __('rapports_rh.field_store') }}</dt>
        <dd>{{ $rapport->magasin }}</dd>
        @foreach (\Kintai\Bundles\RapportsRh\Rapports::champs($rapport->type) as $champ)
            @continue($rapport->{$champ} === null || $rapport->{$champ} === '')
            <dt>{{ $champ === 'effective_date' ? __('rapports_rh.field_effective_date_'.$rapport->type) : __('rapports_rh.field_'.$champ) }}</dt>
            <dd>{!! nl2br(e($rapport->{$champ})) !!}</dd>
        @endforeach
    </dl>

    @if ($rapport->type === 'demission' && $rapport->compte_actif !== null)
        <p role="note">{{ $rapport->compte_actif ? __('rapports_rh.account_active') : __('rapports_rh.account_inactive') }}</p>
    @endif

    @if ($peut_modifier)
        <a class="button" href="{{ route('bundle.rapports-rh.edit', $rapport->id) }}">{{ __('rapports_rh.edit') }}</a>
    @endif

    @if ($peut_supprimer)
        <form method="post" action="{{ route('bundle.rapports-rh.destroy', $rapport->id) }}">
            @csrf
            <button class="button" type="submit" data-confirm="{{ __('rapports_rh.delete_confirm') }}">{{ __('rapports_rh.delete') }}</button>
        </form>
    @endif

    <p><a href="{{ route('bundle.rapports-rh.index') }}">{{ __('rapports_rh.back') }}</a></p>
@endcomponent
