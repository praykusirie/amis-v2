@php($b = $d['body'])
<table class="info" style="margin: 8px 0">
    <tr>
        <td colspan="2"><span class="lbl">Student's Name:</span> {{ strtoupper($d['student']['name']) }}</td>
        <td><span class="lbl">Term:</span> {{ $d['term']['name'] }}</td>
        <td><span class="lbl">Academic Year:</span> {{ $d['term']['academic_year'] }}</td>
    </tr>
    <tr>
        <td><span class="lbl">Date of birth:</span> {{ $d['student']['dob'] }}</td>
        <td><span class="lbl">Gender:</span> {{ $d['student']['gender'] }}</td>
        <td><span class="lbl">Year:</span> {{ $d['class']['name'] }}</td>
        <td><span class="lbl">Register Teacher:</span> {{ $d['homeroom'] }}</td>
    </tr>
</table>

<table>
    <tr>
        <td style="vertical-align: top">
            <table class="grid">
                <tr>
                    <th rowspan="2" style="width: 26%">Subjects</th>
                    @foreach (['monthly' => 'Monthly', 'midterm' => 'Mid-Term', 'endterm' => 'End-Term', 'average' => 'Average'] as $label)
                    <th colspan="2">{{ $label }}</th>
                    @endforeach
                </tr>
                <tr>
                    @foreach (range(1, 4) as $i)
                    <th>Mark</th><th>Grade</th>
                    @endforeach
                </tr>
                @foreach ($b['rows'] as $r)
                <tr>
                    <td class="l">{{ $r['subject'] }}</td>
                    @foreach (['monthly', 'midterm', 'endterm', 'average'] as $key)
                    @php($c = $r['cells'][$key] ?? null)
                    <td>{{ $c === null ? '' : ($c['absent'] ? 'Abs' : $c['value']) }}</td>
                    <td>{{ $c['letter'] ?? '' }}</td>
                    @endforeach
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

@foreach ($b['cpa'] as $group)
<table class="grid" style="margin-top: 8px">
    <tr>
        <th class="l" style="text-align: left">{{ $group['subject'] }}</th>
        @foreach ($group['scale'] as $option)
        <th style="width: 15%">{{ $option }}</th>
        @endforeach
    </tr>
    @foreach ($group['criteria'] as $c)
    <tr>
        <td class="l"><b>{{ $c['name'] }}</b>@if ($c['description']) <span class="muted">- {{ $c['description'] }}</span>@endif</td>
        @foreach ($group['scale'] as $option)
        <td>{{ $c['rating'] === $option ? '✓' : '' }}</td>
        @endforeach
    </tr>
    @endforeach
</table>
@endforeach
