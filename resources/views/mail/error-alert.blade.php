<x-mail::message>
# The site hit an error

**{{ $errorType }}**

{{ $errorMessage }}

Where: {{ $where }}

The full details are in `storage/logs/{{ $logFile }}` on the server. You'll
get at most one email an hour for the same error.
</x-mail::message>
