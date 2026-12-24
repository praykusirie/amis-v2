@extends('reports.cards.layout')
@section('content')
@php($b = $d['body'])
<table class="info" style="margin: 8px 0">
    <tr>
        <td colspan="2"><span class="lbl">Student's Name:</span> {{ strtoupper($d['student']['name']) }}</td>
        <td><span class="lbl">Term:</span> {{ $d['term']['name'] }}</td>
        <td><span class="lbl">Academic Year:</span> {{ $d['term']['academic_year'] }}</td>
    </tr>
    <tr>
        <td><span class="lbl">Year:</span> {{ $d['class']['name'] }}</td>
        <td><span class="lbl">Gender:</span> {{ $d['student']['gender'] }}</td>
        <td><span class="lbl">Total days of school:</span> {{ $d['attendance']['days_of_school'] ?? '' }}</td>
        <td><span class="lbl">Total days absent:</span> {{ $d['attendance']['days_absent'] ?? '' }}</td>
    </tr>
    <tr>
        <td colspan="4"><span class="lbl">Homeroom Teacher:</span> {{ $d['homeroom'] }}</td>
    </tr>
</table>

<table>
    <tr>
        <td style="vertical-align: top">
            <table class="grid">
                <tr>
                    <th style="width: 30%">Subjects</th>
                    @foreach ($b['parts'] as $p)
                    <th>{{ $p['label'] }} ({{ $p['weight'] }}%)</th>
                    @endforeach
                    <th>Average</th>
                    <th>Grade</th>
                </tr>
                @foreach ($b['rows'] as $r)
                <tr>
                    <td class="l">{{ $r['subject'] }}</td>
                    @foreach ($b['parts'] as $p)
                    <td>{{ $r['parts'][$p['key']] }}</td>
                    @endforeach
                    <td>{{ $r['average'] }}</td>
                    <td>{{ $r['grade'] }}</td>
                </tr>
                @endforeach
            </table>
        </td>
        <td style="vertical-align: top; width: 110px; padding-left: 8px">
            <div class="box" style="margin-top: 0">
                <div class="t">Grading Scale</div>
                @foreach ($b['bands'] as $band)
                <div>{{ $band['label'] }} &nbsp; {{ $band['min'] }}-{{ $band['max'] }}</div>
                @endforeach
            </div>
        </td>
    </tr>
</table>
<p style="margin: 6px 0 0 0">{{ $b['criteria'] }}</p>
@endsection
