@component('layouts.app', ['titre' => __('rapports_rh.page_title')])
    <h1>{{ __('rapports_rh.page_title') }}</h1>
    <p>{{ __('rapports_rh.page_hint') }}</p>

    @if (session('statut'))
        <p role="status">{{ session('statut') }}</p>
    @endif

    @if ($peut_creer)
        <p>
            <a class="button" href="{{ route('bundle.rapports-rh.create', 'embauche') }}">{{ __('rapports_rh.new_embauche') }}</a>
            <a class="button" href="{{ route('bundle.rapports-rh.create', 'demission') }}">{{ __('rapports_rh.new_demission') }}</a>
        </p>
    @endif

    <form method="get" action="{{ route('bundle.rapports-rh.index') }}">
        <label for="rh-magasin">{{ __('rapports_rh.filter_store') }}</label>
        <select id="rh-magasin" name="store_id">
            <option value="">{{ __('rapports_rh.filter_all') }}</option>
            @foreach ($magasins as $id => $nom)
                <option value="{{ $id }}" @selected((string) $filtres['store_id'] === (string) $id)>{{ $nom }}</option>
            @endforeach
        </select>

        <label for="rh-type">{{ __('rapports_rh.filter_type') }}</label>
        <select id="rh-type" name="type">
            <option value="">{{ __('rapports_rh.filter_all') }}</option>
            @foreach (['embauche', 'demission'] as $type)
                <option value="{{ $type }}" @selected($filtres['type'] === $type)>{{ __('rapports_rh.type_'.$type) }}</option>
            @endforeach
        </select>

        <label for="rh-annee">{{ __('rapports_rh.filter_year') }}</label>
        <input id="rh-annee" type="number" name="year" min="1900" max="2999" value="{{ $filtres['year'] }}">

        <label for="rh-mois">{{ __('rapports_rh.filter_month') }}</label>
        <select id="rh-mois" name="month">
            <option value="">{{ __('rapports_rh.filter_all') }}</option>
            @foreach (range(1, 12) as $mois)
                <option value="{{ $mois }}" @selected((string) $filtres['month'] === (string) $mois)>{{ $mois }}</option>
            @endforeach
        </select>

        <button class="button" type="submit">{{ __('rapports_rh.filter') }}</button>
    </form>

    @forelse ($rapports as $rapport)
        @if ($loop->first)
            <table>
                <thead>
                    <tr>
                        <th scope="col">{{ __('rapports_rh.col_employee') }}</th>
                        <th scope="col">{{ __('rapports_rh.col_type') }}</th>
                        <th scope="col">{{ __('rapports_rh.col_store') }}</th>
                        <th scope="col">{{ __('rapports_rh.col_date') }}</th>
                    </tr>
                </thead>
                <tbody>
        @endif
                    <tr>
                        <td><a href="{{ route('bundle.rapports-rh.show', $rapport->id) }}">{{ $rapport->employee_name }}</a></td>
                        <td>{{ __('rapports_rh.type_'.$rapport->type) }}</td>
                        <td>{{ $rapport->magasin }}</td>
                        <td>{{ $rapport->effective_date }}</td>
                    </tr>
        @if ($loop->last)
                </tbody>
            </table>
        @endif
    @empty
        <p>{{ __('rapports_rh.none') }}</p>
    @endforelse
@endcomponent
