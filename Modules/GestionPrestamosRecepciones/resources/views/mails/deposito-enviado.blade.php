<x-mail::layout>
<x-slot:header>
<tr>
<td class="header" style="color: #18181b; font-size: 19px; font-weight: bold;">
Plataforma de Gestión de Información · Laboratorio de Invertebrados
</td>
</tr>
</x-slot:header>

<h1>{{ $greeting }}</h1>
@foreach ($introLines as $line)
<p>{{ $line }}</p>
@endforeach
</x-mail::layout>
