#!/bin/sh
# Writes the versions of the witnesses `jobs`, `schedules` and `webhooks`: each one is a copy with one difference.
set -eu
cd "$(dirname "$0")"

copy() {
    rm -rf "jobs/$1" "$1"
    cp -r jobs "$1"
    find "$1" -mindepth 1 -maxdepth 1 \( -name 'with*' -o -name 'in-any-order' -o -name 'delayed-printing' \) \
        -exec rm -r {} +
}

copy without-statistics
rm -r without-statistics/src/Statistics

copy without-printing
rm -r without-printing/src/Printing

copy with-note-language
sed -i 's/public string $text/&, public string $language/' with-note-language/src/Orders/Domain/Events/OrderNoteAdded.php
sed -i "s/\$text, \$this->noteCount/\$text, 'en', \$this->noteCount/" with-note-language/src/Orders/Domain/Order.php
cat > with-note-language/src/Printing/Application/PrintNoteInput.php <<'PHP'
<?php

declare(strict_types=1);

namespace Printshop\Printing\Application;

use Printshop\Printing\Domain\PageId;

final class PrintNoteInput
{
    public PageId $orderId;

    public string $text;

    public string $language;
}
PHP
sed -i -e 's/PageId $orderId, string $text)/PrintNoteInput $input)/' -e 's/match ($text)/match ($input->text)/' \
    -e 's/nextPlace($orderId)/nextPlace($input->orderId)/' -e '/use .*PageId;/d' \
    -e 's/print($orderId, $place, $text,/print($input->orderId, $place, $input->text,/' \
    with-note-language/src/Printing/Application/PrintNote.php

copy in-any-order
sed -i '/^Listen::to/s/;$/->anyOrder();/' in-any-order/src/Printing/EntryPoints/PrintingListeners.php

copy delayed-printing
sed -i "/^Listen::to/s/;\$/->after('2 seconds');/" delayed-printing/src/Printing/EntryPoints/PrintingListeners.php

rm -rf schedules/faults two-schedules
cp -r schedules two-schedules
cat >> two-schedules/src/Meters/EntryPoints/MeterSchedules.php <<'PHP'
Schedule::every('2 minutes', ReadMeter::class);
PHP
mkdir schedules/faults
mv two-schedules schedules/faults/

mv without-statistics without-printing with-note-language in-any-order delayed-printing jobs/

rm -rf webhooks/faults webhook-faults
mkdir webhook-faults
fault() {
    cp -r webhooks "webhook-faults/$1"
    sed -i "/webhooks.cards/$2" "webhook-faults/$1/src/Orders/EntryPoints/OrderRoutes.php"
}
fault no-type 's/->on(.*);$/;/'
fault type-written-twice 's/\(->on(.*)\);$/\1\1;/'
fault value-in-address 's#webhooks/cards#webhooks/cards/{shop}#'
mv webhook-faults webhooks/faults
