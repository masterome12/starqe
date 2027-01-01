<?php
// STARQE assistant — questions about the Live Map and its data.
//
// The answers are help articles (database/seed/map_knowledge.json). This file
// decides when a question is one of those, and adds the figures that only the
// database knows. Nothing here is private: every visitor sees these stations.

const AI_MAP_MIN = 0.55;   // share of the words that must agree, in both directions

// Questions whose wording varies too much to list, in English and Filipino.
// The first match wins. STATION is any word for one.
const AI_MAP_RULES = [
    ['map_log_process', '(logged|recorded)\b.*\b(edit|add|delete|change|STATION)'],
    ['map_inactive_show', '(hide|hides|hidden|show|shows)\b.*\b(inactive|closed|disabled) STATION'],
    ['map_data_source', '(openstreetmap|osm|google)\b.*\bor\b.*\b(database|own|admin|starqe)'],
    ['map_new_station', '(hindi|di|not|isn\'?t|doesn\'?t)\b.*\b(new|bago|bagong) STATION'],
    ['map_filter_availability', '(show|see|filter|makita)\b.*\bonly\b.*\bavailable'],
    ['map_roles', '(admins?|administrators?|guests?|drivers?)\b.*\b(see|do|access|extra)\b.*\b(map|mapa)\b.*\b(cannot|can\'?t|cant|drivers?|guests?|admins?)|\b(difference|extra)\b.*\b(admins?|administrators?|guests?|drivers?)\b.*\b(map|mapa)'],
    ['map_status_maintenance', '(drivers?|users?|customers?|people)\b.*\bstill see\b.*\b(map|mapa|it|them)|\b(set|put)\b.*\bmaintenance\b.*\b(map|mapa)'],
    ['map_edit_process', '(set|put|ibalik|return|change)\b.*\b(back )?(to|sa) (available|busy|full|maintenance)'],
    ['map_location_privacy', '(ligtas|safe|secure)\b.*\b(location|lokasyon)|\b(location|lokasyon)\b.*\b(ligtas|safe|secure)|\b(track|tracks|tracking|know|knows|record|records)\b.*\bwhere i (am|go|drive|went|was)'],
    ['map_personal_data', '^(is|are) (that|it|this|those) (saved|stored|kept)\b'],
    ['map_data_process', '(data|datos)\b.*\b(processed|pinoproseso|pinoprocess|handled|flow)|\b(processed|pinoproseso|pinoprocess)\b.*\b(data|datos)|\bdatabase to\b.*\b(screen|map)|\b(data )?(process|pipeline) (of|behind) the (live )?map'],
    ['map_realtime_status', '(decide|decides|determine|know|knows)\b.*\b(if|whether|kung)\b.*\b(available|free|busy|full)|\b(busy|full|available)\b.*\b(when|pero|kahit|even)\b.*\b(nobody|no one|walang tao|empty|wala namang)'],
    ['map_api', '(api|endpoint|url)\b.*\b(map|mapa|STATION)|\b(map|mapa)\b.*\b(api|endpoint)'],
    ['map_cache', 'cach(e|ed|es|ing)'],
    ['map_load_limit', '(limit|maximum|max)\b.*\bSTATION\b.*\b(map|mapa|load|loads|show|shows)'],
    ['map_near_radius', '(how far|radius|range|limit|gaano kalayo)\b.*\b(near me|nearby|search|nearest)'],
    ['map_nominatim', 'geocod(e|er|ing|es)'],
    ['map_distance_process', 'haversine|great circle'],
    ['map_database', '(table|column|schema)\b.*\b(STATION|coordinates|map)'],
    ['map_coordinates_required', '(no|without|walang|missing|blank) (the )?(coordinates|latitude|longitude)'],
    ['map_blank', '(stuck|keeps? loading|loading forever|naglo ?-?load)|\bwalang (lumalabas|makita|nakikita)( na| ng)? (mga )?STATION\b.*\b(map|mapa)'],
    ['map_guest_access', '(map|mapa)\b.*\b(without|walang|kahit walang|kahit di)\b.*\b(log|logging|sign|signing|account|login)|\b(book|i ?-?book|mag ?-?book|reserve)\b.*\b(without|walang|no)\b.*\baccount'],
    ['map_directions', '(plan|make|draw|create|gumawa)\b.*\b(route|ruta)\b(?!.*\bcharging stops?)'],
    ['map_marker_legend', '(difference|diff|kaibahan)\b.*\b(pins?|markers?)'],
    ['map_plug_types', '(anong|ano|which|what) (plug|connector)s?\b.*\b(kailangan|need|needs|use|uses|gamit|car|fit|fits)'],
    ['map_reschedule', '(re ?-?schedule|resched|ilipat|move|change) (my |ng |the |ang |a |yung )*(booking|schedule|reservation)|\bre ?-?sched(ule)?\b'],
    ['map_popup_ports', '(show|shows|display|displays|makikita)\b.*\b(how many|ilan|ilang|number of)\b.*\b(slots?|ports?)|\bslots?\b.*\b(each|every|bawat) STATION'],
    ['map_ports_process', '(overlap|overlapping|double ?-?book(ed|ing|ings)?)\b.*\b(map|mapa|ports?|slots?)|\b(map|mapa)\b.*\b(overlap|overlapping|double ?-?book)'],
    ['map_address_source', '(address)\b.*\b(from|kinukuha|galing|kinuha|source)|\b(saan|where)\b.*\b(kinukuha|galing|get|come)\b.*\baddress'],
    ['map_hours', '(not|hindi|di) (yet )?(pa )?(open|bukas)|\b(coming soon|malapit nang magbukas)|\b(malalaman|know|tell)\b.*\b(bukas|open)\b'],
    ['map_add_station', '(pwede|puwede|can i|allowed)\b.*\b(magdagdag|mag ?-?add|add|idagdag|maglagay) (ako |ng |ang |a |an |new |bagong )*STATION'],
    ['map_move_pin', '(change|edit|update|palitan|baguhin)\b.*\b(pin|pin location|position|lokasyon ng)\b'],
    ['map_edit_process', '(paano|pano|what)\b.*\b(kung|if)\b.*\b(mali|wrong|mistake)\b.*\b(nailagay|na-?save|i (typed|entered|put|saved))'],
    ['map_report_how', '(who|sino|saan|where|how)\b.*\b(tell|contact|inform|sabihin|complain)\b.*\b(wrong|mali|problem)|^(so |and |eh )?(how|paano|pano|saan|where)\b.*\b(i ?-?report|irereport|report (it|this|that))$'],
    ['map_data_quality', '(trust|rely on|mapagkakatiwalaan)\b.*\b(it|them|this|data|info|information|map|mapa|STATION)'],
    ['map_missing_station', '^is (it|this|the (list|map|data)) complete|\bkumpleto\b.*\b(map|mapa|list|STATION)'],
    ['map_set_coordinates', '(don\'?t|dont|do not|hindi ko|di ko) (know|alam)\b.*\b(coordinates|latitude|longitude)'],
    ['map_add_process', 'fields?\b.*\b(blank|optional|empty|skip)'],
    ['map_filter_connector', '(connectors?|plugs?)\b.*\b(choose|pick|select)'],
    ['map_directions', '^how (do|can|will) i (get|go) there$|^paano (ako )?pumunta (doon|dun|dyan)$'],
    ['map_planning_link', '(planner|urban planner|optimi[sz]er)\b.*\b(same|use|uses|using)\b.*\b(data|stations?|map)|\b(closed|offline|maintenance)\b.*\b(count|counts|counted)\b|\bif (i|we) (add|build|put)\b.*\b(coverage|gaps?)'],
    ['map_duplicate_pin', '(you|nyo|niyo|ninyo|there)\b.*\bduplicates?\b.*\b(STATION|pins?)'],
    ['map_move_pin', '(pins?|markers?|location ng|position)\b.*\b(move|ilipat|ililipat)'],
    ['map_realtime_status', '(real ?time|realtime)\b.*\b(status|statuses|available|ports?)|\b(status|statuses|available|ports?)\b.*\b(real ?time|realtime)|\btotoo\b.*\bavailable|\bhow (do|can) (you|i|we) know\b.*\b(free|available)|\bports?\b.*\b(say|says|shows?)\b.*\b(only|but)\b'],
    ['map_coordinates_process', 'how (did|do|does) (you|starqe|nyo)\b.*\b(coordinates|latitude)'],
    ['map_directions', '(paano|pano|how)\b.*\b(pumunta|makapunta)\b.*\bSTATION\b'],
    ['map_ratings', '(ratings?|reviews?|feedback)'],
    ['map_phone', '(phone|telephone|contact) numbers?'],
    ['map_kwh_history', '(how many|how much|total|ilang)\b.*\b(kwh|energy)\b.*\b(i|ko|my)\b.*\b(charged|used|total)'],
    ['map_charge_cost', '(how much|cost|magkano)\b.*\b(from )?\d+ ?(percent)? to \d+|\b(full charge|fully charge)\b.*\b(cost|magkano)|\b(cost|magkano|how much)\b.*\b(full charge|fully charge)'],
    ['map_location_why', '(why|bakit|bat)\b.*\b(ask|asking|asks|need|needs|want|wants|hinihingi|kailangan|kelangan)\b.*\b(location|lokasyon|gps)'],
    ['map_location_privacy', '(who|sino|anyone|others?|people|drivers?|iba|admins?)\b.*\b(see|know|track|nakikita|makikita|alam)\b.*\b(where i am|my location|location ko|nasaan ako)|\b(save|saves|saving|store|stores|keep|keeps|track|tracks|tracking|sine ?-?save|sinesave|tinatago|nakasave|naka ?-?save|share|shares)\b.*\b((my|ko|aking) location|location ko|where i am)|\b(my location|location ko)\b.*\b(saved|stored|kept|tracked|shared|safe)'],
    ['map_favorites_filter', '(only|just|filter)\b.*\bfavou?rites\b.*\b(map|mapa)'],
    ['map_report_closed', '(closed|sarado|shut down|nagsara)\b.*\b(still|pa rin|parin|pa din|map|mapa)|\b(map|mapa|still)\b.*\b(permanently closed|closed na|sarado)'],
    ['map_know_broken', '(malalaman|know|tell)\b.*\b(sira|broken|down|working|gumagana)'],
    ['map_filter_speed', '(only|filter|lang)\b.*\b(fast|dc)\b.*\b(map|mapa|STATION)'],
    ['map_price_none', '(no|walang|without|missing|zero|blank) (price|presyo)'],
    ['map_price_process', '(prices?|presyo)\b.*\b(map|mapa|shown|app|nakalagay)\b.*\b(actual|real|final|correct|accurate|true|exact|live|updated?|pay|tama|totoo)|\b(actual|real|final|correct|accurate|true|tama|totoo)\b.*\b(prices?|presyo)|\bwho (sets?|decides?)\b.*\bprices?'],
    ['map_power_source', '(how|where|who|paano|pano|saan|accurate|correct)\b.*\b(kw|power|speed)\b.*\b(determined?|decided?|set|from|know|known|calculated?|computed?|come|comes|accurate|correct|galing)'],
    ['map_guest_access', '(need|needs|required?|kailangan|kelangan|must|without|walang)\b.*\b(account|log ?in|sign ?in|sign ?up|register|mag ?-?login|mag ?-?register)\b.*\b(map|mapa)'],
    ['map_set_coordinates', '(click|tap|where|how|paano|pano|saan|dont know|don\'?t know|hindi ko alam|di ko alam)\b.*\b(get|find|set|know|enter|pick|put|ilagay|makuha|kukunin|alam)\b.*\b(coordinates|latitude|longitude|lat long)'],
    ['map_add_process', '(latitude|longitude|coordinates?)\b.*\b(rejected|invalid|refused|error|wont|won\'?t|not accepted|not valid)|\b(tanggapin|rejected|invalid|error|not accept|won\'?t accept)\b.*\b(latitude|longitude|coordinates?)|\b(same|parehong) STATION (twice|again|dalawang beses)|\b(system|starqe|it)\b.*\b(check|checks|validate|validates)\b.*\b(save|saves|saving|saved)|\b(available|free) ports?\b.*\b(more|higher|greater|exceed|bigger|mas marami)\b.*\btotal'],
    ['map_ports_process', 'ports?\b.*\b(automatic|automatically|go down|goes down|decrease|bumababa|nababawasan|nagbabago|by itself)|\b(automatic|automatically|nagbabago|nababawasan)\b.*\bports?|\b(cancel|cancels|cancelled)\b.*\b(slot|port)\b.*\b(open|opens|free|available|back)|\b(difference|diff|kaibahan|pinagkaiba)\b.*\bports?|\bports? (number|count)\b.*\b(wrong|only|mali)|\b(say|says|shows?|nakalagay)\b.*\bports?\b.*\b(only|lang|but)|\b(only|but)\b.*\b(saw|see|one|1)\b.*\bports?'],
    ['map_report_after', '(maayos|maaayos|aayusin|be fixed|get fixed|fix it)\b|\bafter (i|you) report'],
    ['map_log_process', '(old|previous|before|dating|dati)\b.*\b(value|details|changed|edited|binago)|\bwho\b.*\b(see|know|knows)\b.*\b(that )?i (did|deleted|changed|edited|added)'],
    ['map_delete_process', '(binura|buburahin|binubura|burahin|natanggal|tinanggal)\b.*\b(STATION|booking)|\b(instead of|other than|rather than|without) (deleting|removing)|\b(archive|restore|recover) (a |the |it|this |ang )*(STATION)?|\b(get|bring) it back'],
    ['map_status_maintenance', 'maintenance\b.*\b(still|see|show|shows|appear|visible|makikita|nakikita|lalabas)'],
    ['map_edit_process', '(how|paano|pano|can|pwede)\b.*\b(change|set|edit|update|i ?-?set|ilagay|gawing|babaguhin|baguhin|palitan|papalitan|i ?-?edit|i ?-?update|mag ?-?edit)\b.*\b((number of )?ports?|status|address|price|presyo|details|maintenance|name|power|operator|STATION)\b(?!.*\b(booking|report|account)s?\b)'],
    ['map_new_station', '(how soon|gaano katagal|how long|when|kailan|kelan|refresh|i ?-?refresh)\b.*\b(edits?|changes?|binago|pagbabago|inedit|added|idinagdag|dinagdag)\b(?!.*\bbookings?\b)|\b(lalabas|lumabas|lilitaw)\b.*\b(map|mapa)'],
    ['map_data_gaps', '(missing|incomplete|kulang|kulang-kulang) (yung |ang |na |some |any )*(information|info|data|details|impormasyon)|\b(may )?kulang\b.*\b(data|info)'],
    ['map_export', '(columns?|fields?|kasama)\b.*\b(export|csv|download)'],
    ['map_last_updated', '(last|huling|huli)\b.*\b(checked|check|verified|chineck|na ?-?check|updated?|na ?-?update)'],
    ['map_update_process', '(map|mapa|data|STATION|info|information)\b.*\b(updated?|refresh(ed|es)?|ina ?-?update|nag ?-?a ?-?update)\b.*\b(every ?day|daily|weekly|araw araw|araw-araw|regularly|lagi)|\bhow\b.*\b(updated|ina ?-?update)\b.*\b(map|data|STATION)|\bhow\b.*\b(map|data|STATION)\b.*\bupdated'],
    ['map_auto_refresh', '(how often|gaano kadalas|every when)\b.*\b(map|mapa|updated?|updates?|refresh(ed|es)?)'],
    ['map_missing_station', '(cover|covers|covered|sakop|include|includes|kasama)\b.*\b(whole|entire|all|every|buong|lahat)\b|\b(hindi|di|bakit wala|bat wala|walang)\b.*\b(lumalabas|makita|nakikita|nasa)\b.*\bSTATION\b|\bbakit (hindi|di)\b.*\bSTATION\b.*\b(lumalabas|makita|mapa|map)'],
    ['map_cluster', '(pins?|markers?|circles?|bilog)\b.*\b(grouped|group|numbers?|numero|magkakasama)'],
    ['map_accuracy', '(map|mapa|pins?|markers?)\b.*\b(accurate|exact|precise|accuracy|tama|eksakto)|\b(accurate|exact|precise|tama|eksakto)\b.*\b(map|mapa|pins?|markers?)'],
    ['map_distance_process', '(how|paano|pano|accurate|exact|tama|kinukuha|kinukuwenta|kinocompute|straight)\b.*\b(distance|distansya|layo)\b|\b(distance|distansya|layo)\b.*\b(computed?|calculated?|measured?|accurate|exact|tama|straight|kinukuha|kinukuwenta|real road)'],
    ['map_data_quality', '(who|sino|may|does|do|is there|anyone|anybody)\b.*\b(checks?|checking|verify|verifies|verified|nag ?-?ve ?-?verify|nagve-verify|nag ?-?che ?-?check|nagcheck|sumusuri|confirms?)\b.*\b(STATION|data|info|information|map|mapa|details)|\b(totoo|real|legit|fake|peke)\b.*\b(STATION|data|info)|\bSTATION\b.*\b(real|totoo|legit|fake|peke)\b|\b(official|volunteers?|crowdsourced?)\b'],
    ['map_data_source', '(where|saan|san)\b.*\b(get|gets|got|getting|come|comes|came|from|galing|nanggaling|nanggagaling|kinuha|kinukuha|nakuha)\b.*\b(data|info|information|STATION|datos|impormasyon)|\b(data|info|information|datos|STATION list)\b.*\b(come|comes|came) from|\bwho (gives|provides|supplies)\b.*\b(data|info)|\b(source|pinagmulan) (of|ng)\b'],
    ['map_status_process', 'unknown\b.*\bstatus|\bstatus\b.*\bunknown|\b(cannot|can\'?t|cant|hindi pwedeng?|di pwedeng?) (be )?(booked|i ?-?book|book)\b.*\b(why|bakit|STATION|map)|\bSTATION\b.*\b(cannot|can\'?t|cant) be booked'],
    ['map_status_available', '(does|is|ibig sabihin|mean|means)\b.*\bavailable\b.*\b(free port|free right now|bakante)|\bavailable\b.*\b(mean|means|ibig sabihin)\b.*\b(free|bakante)'],
    ['map_realtime_status', 'available\b.*\b(pero|but|tapos)\b.*\b(puno|full|taken|occupied|wala|may tao|in use|used)|\b(how do you know|paano (nyo|niyo|ninyo) (alam|nalalaman))$'],
    ['map_filter_process', '(combine|pagsamahin|both filters|dalawang filter|same time)'],
    ['map_search_noresult', '(nothing|no results?|walang|wala)\b.*\b(shows?|showing|appears?|comes up|found|results?|lumalabas|lumabas)\b(?!.*\bSTATION)'],
    ['map_directions', '(paano|pano|how)\b.*\b(makakuha|makakakuha|kumuha|get|open|use|see)\b.*\b(directions?|route|ruta)'],
    ['map_forgot_password', '(forgot|forget|nakalimutan|reset)\b.*\bpassword'],
    ['map_delete_account', '(delete|close|remove|burahin) (my|ko|ang) account'],
    ['map_personal_data', '(who|what|where|is|are|do|does|sino|ano)\b.*\bmy (personal |own )?(data|information|details)\b|\b(emails?|passwords?)\b.*\b(stored|saved|kept)|\bstored?\b.*\b(emails?|passwords?)'],
    ['map_refund', 'refund'],
    ['map_add_favorite', '(add|save|put)\b.*\b(to|in|sa) (my )?favou?rites?'],
    ['map_database', '(?!.*\b(my|ko|location)\b)where\b.*\b(maps?|STATION|data)\b.*\b(stored|saved|kept)'],
    ['map_route_chargers', '(route|trip|drive|byahe)\b.*\b(charging stops?|stops? to charge)|\bSTATION (along|on) (my|the) (way|route)'],
    ['map_filter_connector', 'filter\b.*\b(ccs ?2?|chademo|type ?2|gb\/?t|plugs?|connectors?)'],
    ['map_report_how', '(how|where|paano|pano|saan|san)\b.*\b(i ?-?report|report|ireport|irereport|mag ?report)\b.*\b(wrong|mali|maling|incorrect|address|info|station|charger|map|mapa|pin|ito)|\b(mali|maling|wrong)\b.*\b(i ?-?report|report|ireport|irereport)'],
    ['map_booking_privacy', '(other|others|anyone|anybody|everyone|people|iba|who|sino)\b.*\b(see|view|makita|makikita|nakikita|nakakakita)\b.*\b(my )?(bookings?|reservations?)'],
    ['map_realtime_status', '(?!.*\b(diff|difference)\b)(really|guaranteed?|sure|totoo|talaga|sigurado)\b.*\b(free|available|live|bakante)|\b(arrive|arrived|got there|dumating|pagdating)\b.*\b(free|used|using|occupied|available|taken|port|charger)|(?<!between )\bavailable\b.*\b(in use|being used|ginagamit|occupied|may gumagamit)|\b(actual|manual)\b.*\bstatus|\bstatus\b.*\b(actual|manual)'],
    ['map_charge_time', '(how long|gaano katagal|ilang oras)\b.*\b(charge|charging|mag ?charge)'],
    ['map_import_process', '(import|bulk|mass)\b.*\bSTATION'],
    ['map_export', '(export|download|csv|geojson|excel)\b.*\b(STATION|map|mapa)|\b(STATION|map|mapa)\b.*\b(csv|geojson|excel)'],
    ['map_data_gaps', '(walang?|without|no|missing) (a )?(barangay|operator)'],
    ['map_move_pin', '(move|change|fix|correct|ilipat|palitan|edit|update)\b.*\b(pins?|markers?|coordinates?|location|position)\b(?!.*\b(my|ko)\b)|\b(move|ilipat) (a |the |ang )?STATION'],
    ['map_delete_process', '(delete|deleting|remove|removing|burahin|tanggalin|undo)\b.*\bSTATION(?!.*\bfavou?rites?)'],
    ['map_new_station', '(how long|when|gaano katagal|kailan|kelan)\b.*\b(see|show|shows|appear|appears|visible|makita|lalabas)\b.*\b(STATION|changes?|edit|update)|\b(how long|gaano katagal)\b.*\b(new|bagong) STATION'],
    ['map_add_station', '(?!.*\b(should|dapat|best|we)\b)(how|where|paano|pano|saan|who|sino|can)\b.*\b(add|create|magdagdag|mag ?dagdag|idagdag|maglagay)\b (ng |ang |a |an |the |my |our |own |new |bagong )*STATION(?!.*\bfavou?rites?)|^(add|create) (a |an |new )*STATION'],
    ['map_add_process', '(validation|validated?|required|duplicates?)\b.*\b(STATION|map)|\bSTATION\b.*\b(validation|validated?|required|duplicates?)|\bmax(imum)? (number of )?ports'],
    ['map_log_process', '(who|sino)\b.*\b(deleted|changed|edited|added|nagbura|nagbago)\b.*\bSTATION|\b(logged|recorded)\b.*\bSTATION'],
    ['map_edit_process', '(how|paano|pano)\b.*\b(edit|update|change|baguhin|palitan)\b.*\b(a|an|the|ang|new)? ?STATION\b(?! (data|status|prices?) (is|are|get|gets))|\b(draft|publish)\b.*\b(STATION|changes?|mode)'],
    ['map_status_maintenance', '(offline|unverified)\b.*\b(mean|means|meaning|status|sabihin)|\b(mean|means|meaning|status|sabihin)\b.*\b(offline|unverified)|\b(grey|gray)\b.*\bSTATION'],
    ['map_blank', '(not|wont|won\'?t|doesn\'?t|doesnt|does not|cant|can\'?t|ayaw|hindi|di)\b.*\b(load|loading|gumana|gumagana|open|working|work|lumalabas|bumukas)\b.*\b(map|mapa)\b|\b(map|mapa)\b.*\b(not|wont|won\'?t|doesn\'?t|doesnt|ayaw)\b.*\b(load|loading|open|gumana|working)'],
    ['map_missing_station', '(does|do|is|are|why)\b.*\b(every|lahat ng|all)\b.*\bSTATION\b.*\b(philippines|pilipinas|country|luzon|visayas|mindanao)|\b(not (showing|listed|on)|missing|hindi lumalabas|di lumalabas|wala sa|konti|kaunti|few)\b.*\b(STATION|map|mapa|list)|\bSTATION\b.*\b(not (showing|listed|on the map)|missing|hindi lumalabas|di lumalabas|wala sa (map|mapa))|\btesla\b.*\b(superchargers?|map)'],
    ['map_ports_process', '(if|when|does|do|will|pag|kapag|kung)\b.*\b(books?|booking|cancel|cancels|reserve|mag ?book|nag ?book)\b.*\b(map|mapa|occupied|free ports?|ports?)\b|\b(who|sino|paano|pano|how)\b.*\b(updates?|nalalaman|nag ?update)\b.*\bports?|\bports?\b.*\b(paano|pano)\b.*\bnalalaman|\b(difference|diff)\b.*\bports?\b.*\bbookings?'],
    ['map_directions', '(paano|pano|how)\b.*\b(pumunta|makapunta|get to|go to)\b.*\bSTATION\b.*\b(map|mapa)'],
    ['map_location_off', '(turn|i|stop|disable|patayin)\b ?-?.*\b(off|sharing|disable|patayin)\b.*\b(location|lokasyon|gps)'],
    ['map_location_denied', '(blocked|denied|enable|turn on|turn it back on|buksan)\b.*\b(location|lokasyon|gps)|\b(location|lokasyon|gps)\b.*\b(blocked|denied|turn (it )?(back )?on)'],
    ['map_location_wrong', '(wrong|mali|maling|inaccurate|off)\b.*\b(blue dot|(my|ko) location|location ko)|\b(my location|blue dot|location ko)\b.*\b(wrong|mali|inaccurate)'],
    ['map_openstreetmap', '(use|using|from|gamit)\b.*\bgoogle( maps?)?$|\b(map )?tiles\b.*\b(from|who|source)|\bwho\b.*\btiles'],
    ['map_dark_mode', '(dark|night|light) (mode|theme)'],
];

// Rules that are about those records on purpose.
const AI_MAP_RECORD_RULES = ['map_forgot_password', 'map_personal_data', 'map_delete_account', 'map_refund', 'map_report_how', 'map_booking_privacy', 'map_ports_process',
    'map_delete_process', 'map_new_station', 'map_log_process', 'map_realtime_status',
    'map_roles', 'map_edit_process', 'map_data_process', 'map_reschedule', 'map_api', 'map_ratings', 'map_status_maintenance', 'map_location_privacy', 'map_planning_link', 'map_data_source', 'map_status_process', 'map_report_after', 'map_guest_access'];

function aiMapRule(string $norm): ?string {
    foreach (AI_MAP_RULES as [$intent, $re]) {
        if (preg_match('/\b(?:' . str_replace('STATION', '(?:(?:ev |charging )?(?:stations?|chargers?|istasyon))', $re) . ')/u', $norm)) return $intent;
    }
    return null;
}

function aiMapArticle(array $kb, float $score): array {
    return $kb + ['overlap' => $score, 'score' => $score, 'confident' => true, 'alternatives' => []];
}

// The map article for a question, or null. It asks for a close match, so that
// "where is the nearest charger" still finds chargers.
function aiMapQuestion(string $message, string $norm): ?array {
    // Lists of people, bookings, reports and areas have live answers. An article
    // that mentions one of those needs a rule of its own or the same wording.
    $record = (bool)preg_match('/\b(users?|drivers?|customers?|accounts?|bookings?|reservations?|reports?|areas?|coverage|dashboard|passwords?|emails?|logs?|sites?|rows)\b/', $norm);
    if ($record && preg_match('/^(which|list|show|all|any|duplicate|pending)\b/', $norm)) return null;
    if (preg_match('/^(list|show)( me)?( all)?( the| our)? (stations?|chargers?)\b/', $norm) || (preg_match('/^(is|are) there (an? |any )?(ev |charging )*(stations?|chargers?)\b/', $norm) && !preg_match('/\b(maps?|mapa|limit|duplicates?)\b/', $norm))) return null;
    // "How far is the nearest station" wants the station.
    if (preg_match('/\b(nearest|closest|pinakamalapit)\b/', $norm) && !preg_match('/\b(decided?|determined?|computed?|calculated?|sorted|find out|know|work|works|nalalaman)\b/', $norm)) return null;
    $rule = aiMapRule($norm);
    if ($rule && (!$record || in_array($rule, AI_MAP_RECORD_RULES, true))
        && ($kb = aiMapArticleFor($rule))) return $kb;

    $about = '/\b(maps?|mapa|markers?|pins?|dot|bilog|clusters?|legend|colou?rs?|kulay|coordinates|latitude|geocoding|leaflet|openstreetmap|osm|osrm|nominatim|'
           . 'gps|location|lokasyon|directions|route|ruta|routing|distance|distansya|layo|far|eta|byahe|travel time|refresh(ed)?|real time|live|sensors?|data|source|information|'
           . 'database|stored?|saved|updated?|accurate|exact|reliable|verified|correct|validated|decided|determined|computed|calculated|estimated|'
           . 'sorted|barangays?|status|statuses|ports?|prices?|presyo|power|kw|listings?|list|connected|hooked|signal|internet|fresh|closed|personal data|ccs2?|chademo|type 2|plugs?|connectors?)\b/';
    // "Which" and "is there" ask for stations. These ask how something works.
    $asks  = '/\b(how|what|whats|why|who|when|explain|describe|does|do|is|are|can|will|where (do|does|did|is|are)|summary|summarize|breakdown|statistics|meaning|difference|diff|'
           . 'paano|pano|ano|anong|bakit|bat|saan (galing|nanggaling|nanggagaling|kinuha|naka)|sino|kailan|kelan|gaano|ba|buod|limitations|limits)\b/';
    // "My saved stations" and the like are the visitor's own lists.
    if (preg_match('/\b(my|ko) (saved|favou?rite|booked|station)/', $norm) && !preg_match('/\b(maps?|mapa|pins?)\b/', $norm)) return null;
    $means = preg_match('/\b(mean|means|meaning|ibig sabihin|difference|diff)\b/', $norm) && preg_match('/\b(busy|full|available|occupied|maintenance|heart|calendar|circle|number)\b/', $norm);
    if (!preg_match($asks, $norm)) return null;
    // One topic word, as in "what are my bookings", is not enough to tell.
    if (preg_match('/^(can|could) (you|i|we) (please )?(list|see|show|find)\b(?!.*\b(barangay|history|when)\b)/', $norm)) return null;
    if ($record) return count(aiMapWords($norm)) > 1 && ($kb = aiMapSearch($norm)) && $kb['score'] >= 0.95 ? $kb : null;
    if (!$means && !preg_match($about, $norm)) return null;
    // A count, price or search in the live data has its own answer.
    if (preg_match('/\b(how many|ilan|ilang|how much|magkano|cheapest|fastest)\b/', $norm) && !preg_match('/\b(maps?|mapa|pins?|barangays?|status)\b/', $norm)) return null;
    // "What is the price per kWh" wants the price, not where prices come from.
    if (preg_match('/\b(prices?|presyo|rates?)\b/', $norm)
        && !preg_match('/\b(from|source|real|accurate|reliable|verified|correct|set|sets|decided|determined|updated?|change|final|different|stored|no|walang|iba|galing|nanggaling|tama|maps?|mapa)\b/', $norm)) return null;
    return aiMapSearch($norm);
}
// The topic words of a question, with different words for one thing made equal.
function aiMapWords(string $s): array {
    static $same = ['diff' => 'difference', 'marker' => 'pin', 'dot' => 'pin', 'icon' => 'pin', 'colour' => 'color', 'kulay' => 'color', 'yellow' => 'amber', 'orange' => 'amber', 'gray' => 'grey',
        'mapa' => 'map', 'calculate' => 'compute', 'determine' => 'compute', 'decide' => 'compute', 'estimate' => 'compute', 'kinukuwenta' => 'compute',
        'work' => 'process', 'gumagana' => 'process', 'refresh' => 'update', 'nag' => 'update', 'nagre' => 'update', 'change' => 'update', 'edit' => 'update', 'distansya' => 'distance', 'kilometer' => 'distance',
        'store' => 'save', 'keep' => 'save', 'record' => 'save', 'save' => 'save', 'information' => 'data', 'info' => 'data', 'detail' => 'data', 'datos' => 'data', 'impormasyon' => 'data',
        'route' => 'direction', 'reservation' => 'booking', 'book' => 'booking', 'charger' => 'station', 'istasyon' => 'station', 'galing' => 'source', 'come' => 'source', 'origin' => 'source', 'lokasyon' => 'location',
        'correct' => 'accurate', 'reliable' => 'accurate', 'precise' => 'accurate', 'trust' => 'accurate', 'tama' => 'accurate', 'presyo' => 'price', 'cost' => 'price', 'rate' => 'price',
        'occupi' => 'busy', 'bakante' => 'available', 'byahe' => 'eta', 'travel' => 'eta', 'layo' => 'distance', 'malayo' => 'distance', 'far' => 'distance', 'pula' => 'red', 'berde' => 'green', 'dagdag' => 'add',
        'magdagdag' => 'add', 'mali' => 'wrong', 'maling' => 'wrong', 'incorrect' => 'wrong', 'bilog' => 'circle', 'cellphone' => 'phone', 'pinoproces' => 'process', 'proseso' => 'process', 'sira' => 'broken', 'login' => 'account', 'signing' => 'account', 'kuryente' => 'power', 'kilowatt' => 'power'];
    static $skip = ['pano' => 1, 'bat' => 1, 'kelan' => 1, 'may' => 1, 'meron' => 1, 'nyo' => 1, 'ninyo' => 1, 'niyo' => 1, 'bang' => 1, 'lang' => 1, 'kang' => 1, 'dito' => 1, 'whats' => 1, 'ang' => 1, 'mga' => 1, 'yung' => 1, 'ano' => 1, 'anong' => 1, 'paano' => 1, 'bakit' => 1, 'saan' => 1, 'sino' => 1, 'kailan' => 1, 'explain' => 1, 'mean' => 1, 'ibig' => 1, 'sabihin' => 1,
        'meaning' => 1, 'actually' => 1, 'really' => 1, 'exactly' => 1, 'each' => 1, 'every' => 1, 'show' => 1, 'have' => 1, 'has' => 1, 'describe' => 1];
    static $known = [];   // the same few hundred words come up in every list
    $out = [];
    foreach (preg_split('/[^a-z0-9]+/', str_replace(['real time', 'real-time'], 'realtime', aiNorm($s)), -1, PREG_SPLIT_NO_EMPTY) as $raw) {
        if (!isset($known[$raw])) {
            $w = (string)array_key_first(aiKbTokens($raw));
            // "updated", "updating" and "updates" are one word.
            $w = preg_replace(['/(?<=..[^aeiou])(ed|ing|es)$/', '/(?<=...)(d)$(?<=ed)/'], ['', ''], $w);
            $w = $same[$w] ?? $same[$w . 'e'] ?? $w;
            $known[$raw] = isset($skip[$w]) ? '' : rtrim($w, 'e');
        }
        if ($known[$raw] !== '') $out[$known[$raw]] = true;
    }
    return $out;
}

// The map article whose wording is closest to the question, or null. Words
// found in few articles count for more, and a word found in none counts most.
// It compares whole lists in PHP because MySQL's index skips words longer than
// 10 letters, such as "coordinates", and the online site has another index.
function aiMapSearch(string $message, float $min = AI_MAP_MIN): ?array {
    static $forms = null, $in = [];
    if ($forms === null) {
        $forms = [];
        // The generated keyword forms hold the same words again, so they are left out.
        $also = aiKbHasVariants() ? " UNION ALL SELECT v.kb_id, v.question FROM kb_variants v JOIN kb_entries e ON e.kb_id=v.kb_id
                                       WHERE e.module='live_map' AND e.admin_only=0 AND v.kind='template'" : '';
        foreach (dbAll("SELECT kb_id, question FROM kb_entries WHERE module='live_map' AND admin_only=0$also") as $r) {
            $words = aiMapWords($r['question']);
            $forms[] = [(int)$r['kb_id'], $words];
            foreach ($words as $w => $_) $in[$w][$r['kb_id']] = true;
        }
    }
    $asked = aiMapWords($message);
    if (!$asked || !$forms) return null;
    $weight = fn(array $words) => array_sum(array_map(fn($w) => log(200 / (count($in[$w] ?? []) + 1)), array_keys($words)));
    $all  = $weight($asked);
    $best = [];
    foreach ($forms as [$id, $words]) {
        $both = array_intersect_key($asked, $words);
        if (!$both) continue;
        $same = $weight($both);
        $a = $same / $all;                          // how much of the question the article covers
        $b = $same / max(.01, $weight($words));     // how much of the article the question covers
        if ($a < $min || $b < $min) continue;
        $score = 2 * $a * $b / ($a + $b);
        if ($score > ($best[$id] ?? 0)) $best[$id] = $score;
    }
    if (!$best) return null;
    arsort($best);
    $ids  = array_slice(array_keys($best), 0, 3);
    $rows = array_column(dbAll('SELECT kb_id, module, intent, question, answer FROM kb_entries WHERE kb_id IN (' . implode(',', $ids) . ')'), null, 'kb_id');
    $kb   = aiMapArticle($rows[$ids[0]], $best[$ids[0]]);
    $kb['alternatives'] = array_map(fn($id) => $rows[$id], array_slice($ids, 1));
    return $kb;
}
// Figures added to an article, or null when it has none.
function aiMapLive(string $intent): ?string {
    $one  = fn(string $sql) => dbOne($sql) ?? [];
    $when = fn($t) => $t ? date('F j, Y, g:i A', strtotime((string)$t)) : 'unknown';
    switch ($intent) {
        case 'map_data_summary':
            $n = $one("SELECT COUNT(*) AS n, COUNT(DISTINCT city) AS cities, COALESCE(SUM(total_ports),0) AS ports, COALESCE(SUM(available_ports),0) AS free_ports,
                              COALESCE(SUM(status='available'),0) AS a, COALESCE(SUM(status='busy'),0) AS b, COALESCE(SUM(status='full'),0) AS f,
                              COALESCE(SUM(status='maintenance'),0) AS m, COALESCE(SUM(charging_type='AC'),0) AS ac, COALESCE(SUM(charging_type='DC'),0) AS dc,
                              COALESCE(SUM(charging_type='AC/DC'),0) AS acdc, MAX(updated_at) AS changed FROM stations");
            return "The map has **{$n['n']} stations** in {$n['cities']} cities and towns, with {$n['ports']} ports, {$n['free_ports']} of them marked free.\n\n"
                 . "• **Status:** {$n['a']} available, {$n['b']} busy, {$n['f']} full, {$n['m']} under maintenance\n"
                 . "• **Type:** {$n['ac']} AC, {$n['dc']} DC, {$n['acdc']} AC/DC\n"
                 . '• **Last change to a station:** ' . $when($n['changed']);
        case 'map_last_updated':
            $last = $one('SELECT station_name, updated_at FROM stations ORDER BY updated_at DESC, station_id DESC LIMIT 1');
            $new  = $one('SELECT station_name, created_at FROM stations ORDER BY created_at DESC, station_id DESC LIMIT 1');
            if (!$last) return null;
            return "The last change to a station was on **{$when($last['updated_at'])}** ({$last['station_name']}). The newest station, {$new['station_name']}, was added on "
                 . "{$when($new['created_at'])}.\n\nAn open map checks for changes every 3 minutes and shows the time of its last check under the station list.";
        case 'map_data_gaps':
            $n = $one("SELECT COUNT(*) AS n, COALESCE(SUM(operator IS NULL OR operator=''),0) AS op, COALESCE(SUM(barangay IS NULL OR barangay=''),0) AS br FROM stations");
            return "STARQE does not store opening hours, plug types, photos, amenities or phone numbers.\n\nOf the {$n['n']} stations, **{$n['br']}** have no barangay recorded and "
                 . "**{$n['op']}** have no operator. Many prices, ports and power ratings, mostly in Manila and Pasig, are placeholders until the operators confirm them.";
        case 'map_power_data':
            $n = $one('SELECT MIN(power_capacity) AS low, MAX(power_capacity) AS high, AVG(power_capacity) AS mid FROM stations');
            $top = array_column(dbAll('SELECT station_name FROM stations WHERE power_capacity=(SELECT MAX(power_capacity) FROM stations) ORDER BY station_name LIMIT 3'), 'station_name');
            if (!$top) return null;
            return 'Power is measured in kW, and a higher number charges faster. Stations on the map range from **' . (float)$n['low'] . ' kW to ' . (float)$n['high'] . ' kW**, and average '
                 . round((float)$n['mid'], 1) . " kW. The most powerful: " . implode(", ", $top) . ". Your car also limits how fast it charges.";
    }
    return null;
}

// "coordinates" or "updated" when a question asks for one of those about a station.
function aiStationFact(string $norm): ?string {
    if (preg_match('/\b(coordinates?|latitude|longitude|lat ?long?|lat lng|gps)\b/', $norm)) return 'coordinates';
    if (preg_match('/\b(when|last|kailan|kelan|huling|how old|how recent|up to date)\b.*\b(updated?|changed|edited|added|old|recent|date|na-?update)\b/', $norm)) return 'updated';
    return null;
}

// True when a question asks how something works or whether it happens, rather
// than for a station, a count or a booking.
function aiExplains(string $norm): bool {
    return (bool)preg_match('/^(so |and |but |pero |eh )?(how (do|does|did|can|is|are|to|will|soon|often|come)|why|what (happens|if|does|do)|who|sino|does|do|did|if|when|paano|pano|bakit|bat|ano mangyayari|gaano|nagbabago|'
        . 'totoo|tama|are (the|these|those|all)|is the|can (the|my|available|users?|drivers?|i (click|set|change|update|edit|undo|trust))|will)\b/', $norm)
        && !preg_match('/\b(near|nearest|nearby|closest|cheapest|fastest|malapit|find|hanap|makahanap|do you have|how (many|much))\b/', $norm);
}

// Common wordings, mostly Filipino, for questions the rest of the code knows in
// other words.
function aiTranslate(string $norm, bool $isAdmin): string {
    $same = [
        '/\bnaka ?-?pending( na)?\b/' => 'pending', '/\blistahan ng( mga)?\b/' => 'list of', '/\b(may )?(mga )?bagong? reports?( ba)?\b/' => 'new reports',
        '/^(pending) (booking|report)$/' => '$1 $2s', '/\blist of pending booking\b/' => 'list of pending bookings',
        '/^most booked( stations?)?$/' => 'busiest station', '/\b(no|zero|0) (available|free|open) ports?\b/' => 'full', '/\bwalang bakante(ng port)?\b/' => 'full',
    ];
    $same += [
        '/^.*\b(last|latest|huling|most recent) (booking|reservation)( ko)?$/' => 'my past bookings', '/^how many times (have|did) i (charged?|booked?)$/' => 'how many bookings do i have',
        '/^(which|what|anong) station do i (use|visit|book|go to)( the)? most( often)?$/' => 'my past bookings',
        '/^.*\bmy next (charging )?(session|charge|slot|schedule)$/' => 'my bookings',
        '/^(which|what|anong) station (has|gets|had|got) the most (bookings?|reservations?|revenue)$/' => 'busiest station', '/^(which|what|anong) station (earns?|earned|makes|made) the most$/' => 'busiest station',
        '/^(anong|ano|saang|which|what) (lugar|areas?|places?) (ang )?(kulang|lack|lacks|lacking|need|needs)\b.*\b(chargers?|stations?)$/' => 'which areas have no charger',
    ];
    if ($isAdmin) $same += [
        '/^sino( ang)? (mga )?huling nag ?-?log ?-?in$/' => 'latest sign ins of users',
        '/^saan (dapat|pwede|magandang|maganda) .*\b(magtayo|maglagay|itayo|ilagay)\b.*$/' => 'where should we build next',
        '/^who (deleted|added|changed|edited) (a |the |this |that )?stations?( recently| last| today| this week)$/' => 'station history logs$3',
    ];
    return preg_replace(array_keys($same), array_values($same), $norm);
}

function aiMapArticleFor(string $intent): ?array {
    $kb = dbOne('SELECT kb_id, module, intent, question, answer FROM kb_entries WHERE intent=? AND admin_only=0', [$intent]);
    return $kb ? aiMapArticle($kb, 1.0) : null;
}
