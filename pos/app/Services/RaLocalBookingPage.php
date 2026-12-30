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

    /** Corrected collection flow only on the bound PhoneLabs testweb host; keep other local pages unchanged. */
    private const PHONELABS_EDITS = [
        "if(flow==='repair'&&S.method!=='store'&&(step===4||(step===5&&S.method!=='collect'))){go(wizardPath(3));return}\n  if(flow==='repair'&&step>5&&step<8&&S.method==='collect'&&!visitTime()){go(wizardPath(5));return}" =>
            "if(flow==='repair'&&S.method!=='store'&&S.method!=='collect'&&(step===4||step===5)){go(wizardPath(3));return}\n  if(flow==='repair'&&S.method==='collect'&&!raCollectionRouteAllowed(step))return;",
        "if(way&&!await quoteRepairWay())return;" =>
            "if(way==='collect'&&(!raCollectionAddressReady()||!raCollectionAppointmentReady())){toast('Check your address and preferred collection time.');return go(wizardPath(raCollectionAddressReady()?5:4))}\n  if(way&&!await quoteRepairWay())return;",
        "name:[S.form.first,S.form.last].map(v=>v.trim()).join(' ')" =>
            "name:raCollectionActive()?String(S.form.first||'').trim():[S.form.first,S.form.last].map(v=>v.trim()).join(' ')",
        "if(delivery||way)d.address={house:S.form.house.trim(),street:S.form.street.trim(),town:S.form.town.trim(),postcode:S.form.postcode.trim()};" =>
            "if(delivery||way)d.address={house:S.form.house.trim(),street:S.form.street.trim(),town:S.form.town.trim(),postcode:S.form.postcode.trim()};\n  if(way==='collect'&&raCollectionListedAddress())d.address.listed=true;",
        " submitting=true;\n const buttons=" =>
            "  const requiresCollectionPayment=type==='repair'&&way==='collect'&&raCollectionPaymentRequired();\n  const normalPayment=type==='repair'&&!requiresCollectionPayment?raNormalPaymentContract():null;\n  if(requiresCollectionPayment){if(!raCollectionPaymentReady())return toast('Choose an available secure payment option.');d.collection_payment=S.collectionPaymentChoice;d.collection_window=S.collectionWindow;if(raCollectionWindowVersion())d.collection_window_version=raCollectionWindowVersion();if(raCollectionPaymentMethods()!==null)d.repair_payment_method=S.repairPaymentMethod;d.visit=dates()[S.dateIndex].iso;}\n  if(normalPayment){if(!raNormalPaymentReady())return toast('Choose an available payment method.');d.repair_payment=S.repairPaymentChoice;if(S.repairPaymentChoice==='online'&&S.repairPaymentMethod)d.repair_payment_method=S.repairPaymentMethod;}\n  const requiresHostedRepairPayment=requiresCollectionPayment||(!!normalPayment&&S.repairPaymentChoice==='online');\n  submitting=true;\n  const buttons=",
        "  S.records.push(r);S.flow=type;" =>
            "   if(requiresHostedRepairPayment){if(r.paid===true&&/^REP-[A-F0-9]{12}$/.test(r.ref)){location.assign('/shop-paid.php?ref='+encodeURIComponent(r.ref));return;}let pay;try{pay=new URL(r.payUrl)}catch{}if(!pay||pay.protocol!=='https:'||pay.hostname!=='checkout.stripe.com'||pay.username||pay.password||(pay.port&&pay.port!=='443'))throw Error('The secure payment link is not available. Retry with the same details.');location.assign(pay.href);return;}\n   S.records.push(r);S.flow=type;",
        "if(way)S.wayQuote=null;toast(e.message||'Please retry with the same details.');" =>
            "if(way&&(!requiresHostedRepairPayment||/charge|coverage|postcode|total has changed|outside our service area/i.test(e.message||'')))S.wayQuote=null;toast(e.message||'Please retry with the same details.');",
        "/time slot|visit time/i.test(e.message||'')" => "/time slot|visit time|collection time|collection window/i.test(e.message||'')",
        "{visitTimes.clear();S.visitTime='';go(wizardPath(5))}" => "{if(way==='collect')raCollectionResetVisit();else{visitTimes.clear();S.visitTime=''}go(wizardPath(5))}",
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
        $script = (string) file_get_contents(resource_path('views/ra/website/local-booking.js'));
        if (RaCollectionRollout::eligible($shop) || RaQuickModels::eligible($shop)) {
            $pilot = $new;
            foreach (self::PHONELABS_EDITS as $find => $replace) {
                if (substr_count($pilot, $find) !== 1) {
                    report(new \RuntimeException('PhoneLabs collection step not added: the storefront page has changed.'));
                    return $html; // Never inject a partial required-payment flow.
                }
                $pilot = str_replace($find, $replace, $pilot);
            }
            $overlay = file_get_contents(resource_path('views/ra/website/phonelabs-collection.js'));
            if ($overlay === false || $overlay === '') return $html;
            $script .= "\n".$overlay;
            if ($shop===(int)config('ra_postcode.collection_payment_shop') && \App\Support\StorefrontTenant::domain()==='testweb.phonelabs.co.uk') {
                $pilot=str_replace([
                    '<div class="formgrid twocol">'."\${field('First name *','first','First name')}\${field('Last name *','last','Last name')}</div>",
                    'S.form.first?.trim()&&S.form.last?.trim()',
                    "[S.form.first,S.form.last].filter(Boolean).join(' ')",
                    "raCollectionActive()?String(S.form.first||'').trim():[S.form.first,S.form.last].map(v=>v.trim()).join(' ')",
                ],[
                    "\${field('Full name *','first','Full name')}",
                    'S.form.first?.trim()',
                    "String(S.form.first||'').trim()",
                    "String(S.form.first||'').trim()",
                ],$pilot);
            }
            if (RaCollectionOnlinePay::normalEnabled($shop)) {
                $inline=file_get_contents(resource_path('views/ra/website/collection-inline-elements.js'));
                if (!$inline) return $html;
                $script.="\n".$inline;
                $pilot=str_replace([
                    'const requiresHostedRepairPayment=',
                    'const r=await submitShopRequest({...d,key});',
                    'if(requiresHostedRepairPayment){if(r.paid===true&&/^REP-',
                    "if(S.pay!=='store' && !(a==='submitrepair'",
                    "S.fulfilment==='Home delivery'?'Request delivery':'Confirm collection'",
                ],[
                    "if(type==='buy'){if(!raRetailReady())return toast('Choose an available payment method.');d.retail_payment=S.retailPayment;}\n  const requiresHostedRepairPayment=d.retail_payment==='online'||",
                    "const klarna=requiresHostedRepairPayment&&S.hostedKlarna===type&&raKlarnaAvailable(type);\n  if(requiresHostedRepairPayment&&raUsesElements(type)&&!klarna&&typeof window.Stripe!=='function')throw Error('Stripe could not load. Please refresh and try again.');\n  const r=await raSubmitPayment({...d,key,...(requiresHostedRepairPayment&&raUsesElements(type)?{inline_elements:true}:{}),...(klarna?{hosted_klarna:true}:{})},slot,requiresHostedRepairPayment);",
                    'if(requiresHostedRepairPayment){if(r.payElements){await raInlineElementsMount(r.payElements,type,r.total);return;}if(r.paid===true&&/^(?:REP|ORD)-',
                    "if(!raRetailReady()&&!raNormalPaymentContract()&&S.pay!=='store' && !(a==='submitrepair'",
                    "S.retailPayment==='pay_at_store'?'Confirm collection':'Continue to secure payment'",
                ],$pilot);
            }
            if (RaQuickModels::eligible($shop)) {
                $address = file_get_contents(resource_path('views/ra/website/signed-repair-address.js'));
                if (!$address || substr_count($pilot,"if(way==='collect'&&raCollectionListedAddress())d.address.listed=true;")!==1) return $html;
                $pilot = str_replace("if(way==='collect'&&raCollectionListedAddress())d.address.listed=true;",
                    "if((way==='collect'&&raCollectionListedAddress())||(['postal','home'].includes(way)&&raSignedListedRepairAddress()))d.address.listed=true;",$pilot);
                $script .= "\n".$address;
            }
            $new = $pilot;
        }
        return str_replace('__RA_LOCAL_BOOKING__', $script, $new);
    }
}
