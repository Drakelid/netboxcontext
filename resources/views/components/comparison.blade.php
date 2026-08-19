{{--
    NetBox intent against LibreNMS observation.

    Status is carried by a text indicator and a word, never by colour alone.
    Every value is escaped: NetBox descriptions are operator-entered free text
    and are never treated as markup.
--}}
@if(!empty($comparisons))
    <table class="table table-condensed" style="margin-bottom: 0;">
        <thead>
        <tr>
            <th style="width: 22%;">Field</th>
            <th style="width: 32%;">NetBox</th>
            <th style="width: 32%;">LibreNMS</th>
            <th style="width: 14%;">Result</th>
        </tr>
        </thead>
        <tbody>
        @foreach($comparisons as $row)
            <tr>
                <td>{{ $row->field }}</td>
                <td>{{ $row->display($row->netboxValue) }}</td>
                <td>{{ $row->display($row->libreNmsValue) }}</td>
                <td class="{{ $row->status->cssClass() }}">
                    <span aria-hidden="true">{{ $row->status->indicator() }}</span>
                    <span>{{ $row->status->label() }}</span>
                </td>
            </tr>
            @if($row->isMismatch() && $row->message)
                <tr>
                    <td colspan="4" class="text-muted" style="border-top: 0; padding-top: 0;">
                        <small>{{ $row->message }}</small>
                    </td>
                </tr>
            @endif
        @endforeach
        </tbody>
    </table>
@endif
