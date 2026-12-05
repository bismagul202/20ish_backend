@if ($history?->count())
    <details class="panel builder-history">
        <summary>Revision history</summary>
        <div class="scroll"><table>
            <thead><tr><th>Revision</th><th>Action</th><th>Editor</th><th>Saved</th><th>Restore</th></tr></thead>
            <tbody>
                @foreach ($history as $entry)
                    <tr>
                        <td>#{{ $entry->id }} @if ($entry->id === $publishedRevision)<span class="pill pill-live">Published</span>@endif</td>
                        <td>{{ ucfirst($entry->action) }}</td>
                        <td>{{ $entry->editor?->name ?? 'System' }}</td>
                        <td>{{ $entry->created_at->format('d M Y H:i') }} UTC</td>
                        <td>
                            <form method="post" action="{{ $restoreUrl($entry->id) }}" onsubmit="return confirm('Replace the saved draft with this revision?')">
                                @csrf
                                <input type="hidden" name="revision" value="{{ $version }}">
                                <button class="quiet">Restore to draft</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table></div>
        @if ($history->hasPages())
            <nav class="pagination" aria-label="Revision pages">
                @if ($history->previousPageUrl())<a href="{{ $history->previousPageUrl() }}">Previous</a>@endif
                <span>Page {{ $history->currentPage() }} of {{ $history->lastPage() }}</span>
                @if ($history->nextPageUrl())<a href="{{ $history->nextPageUrl() }}">Next</a>@endif
            </nav>
        @endif
    </details>
@endif
