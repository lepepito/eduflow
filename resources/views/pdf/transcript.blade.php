@extends('pdf.sheet')

@section('title', 'Relevé de notes')
@section('foot')Relevé édité le {{ $formats->date($issuedAt) }} à {{ $issuedAt->format('H:i') }}. Seules les notes publiées y figurent.@endsection

@section('content')
    <table class="head">
        <tr>
            <td>
                <h1>Relevé de notes</h1>
                <p>{{ $user->name }}<br>
                    @if ($user->registration_number)<span class="soft">N° {{ $user->registration_number }}</span>@endif
                </p>
            </td>
            <td class="brand">EduFlow<br><span class="soft" style="font-weight: normal; font-size: 10pt">{{ $user->institution?->name }}</span></td>
        </tr>
    </table>

    @forelse ($courses as $item)
        <h2>{{ $item['course']['title'] }} <span class="soft" style="font-weight: normal">{{ $item['course']['code'] }}</span></h2>
        <table class="lines">
            <tr><th style="width: 60%">Évaluation</th><th style="width: 20%">Publiée le</th><th class="num" style="width: 20%">Note sur {{ $formats->scale }}</th></tr>
            @foreach ($item['grades'] as $grade)
                <tr>
                    <td>{{ $grade['label'] }}
                        @if ($grade['rectifications']->isNotEmpty())<br><span class="soft" style="font-size: 8.5pt">Note rectifiée, auparavant {{ $formats->score($grade['rectifications']->last()['old_value']) }}</span>@endif
                    </td>
                    <td>{{ $formats->date($grade['published_at']) }}</td>
                    <td class="num hand {{ $grade['value'] < $item['pass_mark'] ? 'low' : '' }}">{{ $formats->score($grade['value']) }}</td>
                </tr>
            @endforeach
            @if ($item['final'])
                <tr>
                    <td><strong>Note finale</strong></td>
                    <td>{{ $formats->date($item['final']['published_at']) }}</td>
                    <td class="num hand {{ $item['final']['value'] < $item['pass_mark'] ? 'low' : '' }}">{{ $formats->score($item['final']['value']) }}</td>
                </tr>
            @endif
        </table>
    @empty
        <p>Aucune note publiée à ce jour.</p>
    @endforelse
@endsection
