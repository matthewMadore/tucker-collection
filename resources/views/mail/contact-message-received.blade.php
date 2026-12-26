<x-mail::message>
# {{ $contactMessage->topic->label() }}

From {{ $contactMessage->name }} ({{ $contactMessage->email }})
@if ($pieceName)
about **{{ $pieceName }}**
@endif

{{ $contactMessage->message }}

Reply to this email to answer them.

<x-mail::button :url="$messagesUrl">
Open Messages
</x-mail::button>
</x-mail::message>
