<?php

namespace App\Services;

/**
 * Adds the address list and the collection time step to the storefront page of shops on the local postcode service.
 * Every other shop is served the shared page exactly as it is, so nothing changes for them.
 */
final class RaLocalBookingPage
{
    /** Exact text in dedicated-shop.html => what it becomes. Each must be there once, or the page is left alone. */
    private const EDITS = [
        // Collection has a time step; the other address-based ways still skip steps 4 and 5.
        "&&S.method!=='store'&&(step===4||step===5)){go(wizardPath(3));return}" => "&&S.method!=='store'&&(step===4||(step===5&&S.method!=='collect'))){go(wizardPath(3));return}\n  if(flow==='repair'&&step>5&&step<8&&S.method==='collect'&&!visitTime()){go(wizardPath(5));return}",
        "d.model=S.model;if(!post&&!way)d.visit=" => "d.model=S.model;if(!post&&(!way||way==='collect'))d.visit=",
        "S.wayQuote={key,pence:q.feePence};return true;" => "S.wayQuote={key,pence:q.feePence,miles:q.miles};return true;",
        "\nloadCatalogue();\n</script>" => "\n__RA_LOCAL_BOOKING__\nloadCatalogue();\n</script>",
    ];

    public static function apply(string $html, int $shop): string
    {
        if (!RaLocalPostcodeLookup::enabledFor($shop)) return $html;
        $new = $html;
        foreach (self::EDITS as $find => $replace) {
            if (substr_count($new, $find) !== 1) {
                report(new \RuntimeException('Local booking step not added: the storefront page has changed.'));
                return $html;
            }
            $new = str_replace($find, $replace, $new);
        }
        return str_replace('__RA_LOCAL_BOOKING__', (string) file_get_contents(resource_path('views/ra/website/local-booking.js')), $new);
    }
}
