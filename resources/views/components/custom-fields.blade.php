{{--
    NetBox custom fields.

    Values were reduced to strings server-side and are escaped here. A field
    whose value is an http(s) URL becomes a link; anything else — javascript:,
    data:, a relative path — is rendered as text.
--}}
@if(!empty($fields))
    <table class="table table-condensed" style="margin-bottom: 0;">
        <tbody>
        @foreach($fields as $field)
            <tr>
                <td style="width: 40%;">{{ $field['label'] }}</td>
                <td>
                    @if($field['url'])
                        <a href="{{ $field['url'] }}" rel="noopener noreferrer" target="_blank">{{ $field['value'] }}</a>
                    @else
                        {{ $field['value'] }}
                    @endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endif
