<dialog class="panel builder-dialog" data-site-media data-library-url="{{ route('cms.media.index', [], false) }}">
    <h2>Media Library</h2>
    <label>Search images <input type="search" data-site-media-search></label>
    <p role="status" data-site-media-status></p>
    <div class="builder-media-results" data-site-media-results></div>
    <div class="photo-actions">
        <button type="button" class="quiet" data-site-media-page="-1">Previous</button>
        <button type="button" class="quiet" data-site-media-page="1">Next</button>
        <button type="button" class="quiet" data-close-editor-dialog>Close</button>
    </div>
</dialog>
