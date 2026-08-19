<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Tests\Unit;

use LibreNMS\Plugins\NetBoxContext\Support\CustomFieldFormatter;
use PHPUnit\Framework\TestCase;

class CustomFieldFormatterTest extends TestCase
{
    public function test_it_formats_every_json_type_netbox_can_return(): void
    {
        $this->assertSame('Eviny', CustomFieldFormatter::format('Eviny'));
        $this->assertSame('42', CustomFieldFormatter::format(42));
        $this->assertSame('Yes', CustomFieldFormatter::format(true));
        $this->assertSame('No', CustomFieldFormatter::format(false));
        $this->assertSame('a, b', CustomFieldFormatter::format(['a', 'b']));
        $this->assertSame('Oslo', CustomFieldFormatter::format(['id' => 3, 'display' => 'Oslo', 'url' => 'x']));
    }

    public function test_empty_values_are_dropped_rather_than_rendered_as_blank_rows(): void
    {
        $this->assertNull(CustomFieldFormatter::format(null));
        $this->assertNull(CustomFieldFormatter::format(''));
        $this->assertNull(CustomFieldFormatter::format('   '));
        $this->assertNull(CustomFieldFormatter::format([]));
    }

    public function test_only_http_urls_become_links(): void
    {
        $this->assertSame('https://wiki.example/x', CustomFieldFormatter::safeUrl('https://wiki.example/x'));
        $this->assertNull(CustomFieldFormatter::safeUrl('javascript:alert(1)'));
        $this->assertNull(CustomFieldFormatter::safeUrl('data:text/html,<script>'));
        $this->assertNull(CustomFieldFormatter::safeUrl('/relative/path'));
    }

    public function test_it_filters_to_the_configured_fields_and_labels_them(): void
    {
        $rows = CustomFieldFormatter::prepare([
            'partner' => 'Eviny',
            'service_id' => 'EV-102923',
            'purchase_order' => 'PO-1',
        ], ['partner', 'service_id']);

        $this->assertCount(2, $rows);
        $this->assertSame('Partner', $rows[0]['label']);
        $this->assertSame('Service ID', $rows[1]['label']);
    }

    public function test_an_empty_allow_list_shows_everything(): void
    {
        $rows = CustomFieldFormatter::prepare(['partner' => 'Eviny', 'criticality' => 'High']);

        $this->assertCount(2, $rows);
    }

    public function test_markup_in_a_value_is_kept_as_text_for_the_view_to_escape(): void
    {
        // Nothing here unescapes or interprets NetBox content; the value is a
        // plain string and the Blade layer escapes it.
        $value = CustomFieldFormatter::format('<script>alert(1)</script>');

        $this->assertSame('<script>alert(1)</script>', $value);
    }
}
