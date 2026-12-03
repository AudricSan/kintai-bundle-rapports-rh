@php($creation = $mode === 'create')
@component('layouts.app', ['titre' => $creation ? __('rapports_rh.compose_'.$type) : __('rapports_rh.edit_title')])
    <h1>{{ $creation ? __('rapports_rh.compose_'.$type) : __('rapports_rh.edit_title') }}</h1>

    @if ($errors->any())
        <ul role="alert">
            @foreach ($errors->all() as $erreur)
                <li>{{ $erreur }}</li>
            @endforeach
        </ul>
    @endif

    @if ($cibles === [])
        <p>{{ __('rapports_rh.no_target') }}</p>
    @else
        <form method="post" action="{{ $creation ? route('bundle.rapports-rh.store') : route('bundle.rapports-rh.update', $rapport['id']) }}">
            @csrf
            @if ($creation)
                <input type="hidden" name="type" value="{{ $type }}">
                <label for="rh-magasin">{{ __('rapports_rh.field_store') }}</label>
                <select id="rh-magasin" name="store_id" required>
                    @foreach ($cibles as $id => $magasin)
                        <option value="{{ $id }}" @selected((string) old('store_id', $rapport['store_id'] ?? '') === (string) $id)>{{ $magasin['nom'] }}</option>
                    @endforeach
                </select>
            @else
                <p><strong>{{ $cibles[array_key_first($cibles)]['nom'] }}</strong></p>
            @endif

            {{-- Sans script : les membres de chaque magasin sont listés par groupe ; le serveur refuse un employé d'un autre magasin. --}}
            <label for="rh-employe">{{ __('rapports_rh.field_user') }}</label>
            <select id="rh-employe" name="user_id">
                <option value="">{{ __('rapports_rh.field_user_none') }}</option>
                @foreach ($cibles as $magasin)
                    <optgroup label="{{ $magasin['nom'] }}">
                        @foreach ($magasin['membres'] as $membreId => $membre)
                            <option value="{{ $membreId }}" @selected((string) old('user_id', $rapport['user_id'] ?? '') === (string) $membreId)>{{ $membre['nom'] }}</option>
                        @endforeach
                    </optgroup>
                @endforeach
                {{-- Employé rattaché qui a quitté le magasin : proposé quand même, pour que la modification ne le détache pas. --}}
                @if (! $creation && ($rapport['user_id'] ?? null) !== null && ! isset($cibles[(int) $rapport['store_id']]['membres'][(int) $rapport['user_id']]))
                    <option value="{{ $rapport['user_id'] }}" @selected((string) old('user_id', $rapport['user_id']) === (string) $rapport['user_id'])>{{ $rapport['employee_name'] }}</option>
                @endif
            </select>
            <small>{{ __('rapports_rh.field_user_hint') }}</small>

            @foreach ($champs as $champ)
                @php($etiquette = $champ === 'effective_date' ? __('rapports_rh.field_effective_date_'.$type) : __('rapports_rh.field_'.$champ))
                @php($valeur = old($champ, $rapport[$champ] ?? ''))
                <label for="rh-{{ $champ }}">{{ $etiquette }}</label>
                @if (in_array($champ, ['address', 'notes', 'reason', 'resignation_notice'], true))
                    <textarea id="rh-{{ $champ }}" name="{{ $champ }}" rows="4" maxlength="2000">{{ $valeur }}</textarea>
                @else
                    <input id="rh-{{ $champ }}" type="{{ in_array($champ, ['effective_date', 'birth_date'], true) ? 'date' : ($champ === 'email' ? 'email' : 'text') }}" name="{{ $champ }}" value="{{ $valeur }}" @required($champ === 'employee_name')>
                @endif
            @endforeach

            <button class="button" type="submit">{{ __('rapports_rh.save') }}</button>
        </form>
    @endif

    <p><a href="{{ route('bundle.rapports-rh.index') }}">{{ __('rapports_rh.back') }}</a></p>
@endcomponent
