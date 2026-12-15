<html>
@if($testversand ?? false)
<p><b>TEST – Testversand nach Deploy, keine echte Anfrage.</b></p>
@endif
<h1>Kontaktformular</h1>
<table>
    <tr>
        <td><b>Nummer:</b></td>
        <td>{{ ($testversand ?? false) ? 'TEST' : $kontakt->nummer }}</td>
    </tr>
    <tr>
        <td><b>Name:</b></td>
        <td>{{ $kontakt->name }}</td>
    </tr>
    <tr>
        <td><b>E-Mail:</b></td>
        <td><a href="mailto:{{ $kontakt->email }}">{{ $kontakt->email }}</a></td>
    </tr>
    @if(!empty($kontakt->telefon))
        <tr>
            <td><b>Telefon:</b></td>
            <td>{{ $kontakt->telefon }}</td>
        </tr>
    @endif
    @if(!empty($kontakt->website))
        <tr>
            <td><b>Website:</b></td>
            <td>{{ $kontakt->website }}</td>
        </tr>
    @endif
    @if(trim((string) $kontakt->nachricht) !== '')
        <tr>
            <td><b>Mitteilung:</b></td>
            <td>{{ $kontakt->nachricht }}</td>
        </tr>
    @endif
    @if($kontakt->file_name)
        <tr>
            <td><b>Datei:</b></td>
            <td><a href="{{ $fileUrl }}">{{$kontakt->file_name}}.{{$kontakt->file_type}}</a></td>
        </tr>
    @endif
    <tr>
        <td><b>Datenverarbeitung:</b></td>
        <td>{{ $kontakt->datenverarbeitung == 1 ? 'ja' : 'nein'}}</td>
    </tr>
    <tr>
        <td><b>Datum:</b></td>
        <td>{{ $kontakt->created_at }}</td>
    </tr>
    <tr>
        <td><b>Site:</b></td>
        <td>{{ $kontakt->url }}</td>
    </tr>
    @foreach($herkunftZeilen as $bezeichnung => $wert)
        <tr>
            <td><b>{{ $bezeichnung }}:</b></td>
            <td>{{ $wert }}</td>
        </tr>
    @endforeach
</table>
</html>
