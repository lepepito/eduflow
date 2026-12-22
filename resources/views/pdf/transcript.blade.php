@extends('pdf.sheet')

@php($score = fn ($value) => rtrim(rtrim(number_format((float) $value, 2, ',', ''), '0'), ','))

@section('title', 'Relevé de notes')
@section('foot')Relevé édité le {{ $issuedAt->locale('fr')->isoFormat('D MMMM YYYY à HH:mm') }}. Seules les notes publiées y figurent.@endsection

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
            <tr><th style="width: 60%">Évaluation</th><th style="width: 20%">Publiée le</th><th class="num" style="width: 20%">Note sur 20</th></tr>
            @foreach ($item['grades'] as $grade)
                <tr>
                    <td>{{ $grade['label'] }}
                        @if ($grade['rectifications']->isNotEmpty())<br><span class="soft" style="font-size: 8.5pt">Note rectifiée, auparavant {{ $score($grade['rectifications']->last()['old_value']) }}</span>@endif
                    </td>
                    <td>{{ $grade['published_at']->format('d/m/Y') }}</td>
                    <td class="num hand {{ $grade['value'] < $item['pass_mark'] ? 'low' : '' }}">{{ $score($grade['value']) }}</td>
                </tr>
            @endforeach
            @if ($item['final'])
                <tr>
                    <td><strong>Note finale</strong></td>
                    <td>{{ $item['final']['published_at']->format('d/m/Y') }}</td>
                    <td class="num hand {{ $item['final']['value'] < $item['pass_mark'] ? 'low' : '' }}">{{ $score($item['final']['value']) }}</td>
                </tr>
            @endif
        </table>
    @empty
        <p>Aucune note publiée à ce jour.</p>
    @endforelse
@endsection
