#!/bin/sh
# Writes the versions of some witnesses: each one is a copy with one difference.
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

rm -rf schedules/faults schedules/on-even-minutes two-schedules on-even-minutes
cp -r schedules two-schedules
cp -r schedules on-even-minutes
sed -i "s/every('1 minute', ReadMeter/cron('*\/2 * * * *', ReadMeter/" \
    on-even-minutes/src/Meters/EntryPoints/MeterSchedules.php
cat >> two-schedules/src/Meters/EntryPoints/MeterSchedules.php <<'PHP'
Schedule::every('2 minutes', ReadMeter::class);
PHP
mkdir schedules/faults
mv two-schedules schedules/faults/
mv on-even-minutes schedules/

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

rm -rf files/faults guarded-public-file
cp -r files guarded-public-file
sed -i -e "/'getPicture'/s/->public()/&->guard(EveryUser::class)/" \
    -e 's/^use .*DocumentQueries;/&\nuse Paperwork\\Documents\\Application\\EveryUser;/' \
    guarded-public-file/src/Documents/EntryPoints/DocumentRoutes.php
cat > guarded-public-file/src/Documents/Application/EveryUser.php <<'PHP'
<?php

declare(strict_types=1);

namespace Paperwork\Documents\Application;

use Orbel\Application\Caller;
use Orbel\Security\Guard;
use Override;

final readonly class EveryUser implements Guard
{
    #[Override]
    public function allows(Caller $caller): bool
    {
        return true;
    }
}
PHP
mkdir files/faults
mv guarded-public-file files/faults/

# Writes in the file `Channels` the lines of this fault for the SMS.
rm -rf notifications/faults notification-faults
mkdir notification-faults
channels() {
    cp -r notifications "notification-faults/$1"
    file="notification-faults/$1/src/Notifications/Infrastructure/Channels.php"
    sed -i '/^Channel::sms/d' "$file"
    printf '%s\n' "$2" >> "$file"
}
channels no-company ''
channels two-lines 'Channel::sms(AlphaSms::class); Channel::sms(BetaSms::class);'
channels too-many-weights 'Channel::sms(AlphaSms::class, BetaSms::class)->weights(3, 2, 1);'
channels too-few-weights 'Channel::sms(AlphaSms::class, BetaSms::class)->weights(3);'
channels failover-and-weights 'Channel::sms(AlphaSms::class, BetaSms::class)->failover()->weights(1, 1);'
channels failover-and-sticky 'Channel::sms(AlphaSms::class, BetaSms::class)->failover()->sticky();'
channels sticky-and-weights 'Channel::sms(AlphaSms::class, BetaSms::class)->sticky()->weights(1, 1);'
channels prefix-on-last-line "Channel::sms(AlphaSms::class)->forPrefix('+225');"
channels wrong-company 'Channel::sms(MetaWhatsapp::class);'
cp -r notifications notification-faults/scheduled-notification
cat > notification-faults/scheduled-notification/src/Orders/Application/ShopOpeningNotification.php <<'PHP'
<?php

namespace Florist\Orders\Application;

use Orbel\Application\Caller;
use Orbel\Notifications\Notification;
use Orbel\Notifications\SmsMessage;

final readonly class ShopOpeningNotification extends Notification
{
    public function toSms(Caller $caller): SmsMessage
    {
        return new SmsMessage('+22890000000', 'The shop is open.');
    }
}
PHP
cat > notification-faults/scheduled-notification/src/Orders/EntryPoints/OrderSchedules.php <<'PHP'
<?php

use Florist\Orders\Application\ShopOpeningNotification;
use Orbel\Jobs\Schedule;

Schedule::daily('08:00', ShopOpeningNotification::class);
PHP
mv notification-faults notifications/faults

# `push` only holds what it adds to `accounts`.
rm -rf push/faults push/two-companies push/own-phones*
cp -r accounts whole-push
cp -r push/. whole-push/
rm -rf push push-faults
mkdir push-faults
devices() {
    cp -r whole-push "push-faults/$1"
    file="push-faults/$1/src/Notifications/Infrastructure/Channels.php"
    sed -i -e '/^Channel::push/d' -e 's/^use .*AlphaPush;/&\nuse Accounts\\Notifications\\Infrastructure\\BetaPush;/' "$file"
    printf '%s\n' "$2" >> "$file"
}
# The project `own-phones` keeps the phones itself: without the table of the core, it has its own.
keepsPhones() {
    devices "$1" "$2"
    cp -r own-phones/. "push-faults/$1/"
    rm "push-faults/$1/"migrations/*_create_push_devices.sql
}
keepsPhones own-phones 'Channel::push(AlphaPush::class);'
keepsPhones own-phones-and-two-companies 'Channel::push(AlphaPush::class, BetaPush::class);'
devices two-companies 'Channel::push(AlphaPush::class, BetaPush::class);'
devices no-company ''
rm push-faults/no-company/src/Notifications/Infrastructure/Channels.php
devices failover 'Channel::push(AlphaPush::class, BetaPush::class)->failover();'
devices weights 'Channel::push(AlphaPush::class, BetaPush::class)->weights(1, 1);'
devices sticky 'Channel::push(AlphaPush::class, BetaPush::class)->sticky();'
devices for-prefix "Channel::push(AlphaPush::class, BetaPush::class)->forPrefix('+225');"
devices wrong-company 'Channel::push(AlphaSms::class);'
cp notifications/src/Notifications/Infrastructure/AlphaSms.php push-faults/wrong-company/src/Notifications/Infrastructure/
sed -i 's/Florist/Accounts/' push-faults/wrong-company/src/Notifications/Infrastructure/AlphaSms.php
sed -i 's/^use .*BetaPush;/use Accounts\\Notifications\\Infrastructure\\AlphaSms;/' \
    push-faults/wrong-company/src/Notifications/Infrastructure/Channels.php
mv whole-push push
mv push-faults/two-companies push-faults/own-phones* push/
mv push-faults push/faults
rm -r own-phones

# The checks of the repository refuse a class that asks for an inner class of the core.
rm -rf faults/inner-class
mkdir -p faults/inner-class/src/Doors/Application faults/inner-class/src/Doors/EntryPoints
cp faults/unread-file/program faults/inner-class/
cat > faults/inner-class/src/Doors/Application/DoorKeeper.php <<'PHP'
<?php

declare(strict_types=1);

namespace InnerClass\Doors\Application;

use Orbel\Security\CallerCheck;

final readonly class DoorKeeper
{
    public function __construct(private CallerCheck $callers) {}

    public function isKnown(string $authorization): bool
    {
        return $this->callers->authenticate($authorization, '')->caller->id !== '';
    }
}
PHP
cat > faults/inner-class/src/Doors/Application/OpenDoor.php <<'PHP'
<?php

declare(strict_types=1);

namespace InnerClass\Doors\Application;

use Orbel\Application\Caller;

final readonly class OpenDoor
{
    public function __construct(private DoorKeeper $keeper) {}

    public function run(Caller $caller): void
    {
        $this->keeper->isKnown('');
    }
}
PHP
cat > faults/inner-class/src/Doors/EntryPoints/DoorRoutes.php <<'PHP'
<?php

declare(strict_types=1);

use InnerClass\Doors\Application\OpenDoor;
use Orbel\Routing\Route;

Route::post('/v1/doors', OpenDoor::class, 204)->public();
PHP

# Its class is in a package that is not installed, so no tool can read this file in the repository.
rm -rf faults/missing-package
mkdir -p faults/missing-package/src/Users/EntryPoints
cp faults/unread-file/program faults/missing-package/
cat > faults/missing-package/src/Users/EntryPoints/SignInMethods.php <<'PHP'
<?php

declare(strict_types=1);

use Orbel\SignIn\SignInMethod;

SignInMethod::emailOtp();
PHP

# The largest limits that a route and a file can say, then one more.
rm -rf largest-limits files/largest-limits faults/page-size faults/body-size faults/route-timeout
parcels=src/Parcels/EntryPoints/ParcelRoutes.php
trials=src/Trials/EntryPoints/TrialRoutes.php
archive=src/Documents/Application/AddArchiveInput.php
page_size() { sed -i "/'listParcels'/s/;\$/->maxPageSize($2);/" "$1/$parcels"; }
body_size() { sed -i "/note-counts/s/'5 MB'/'$2 MB'/" "$1/$trials"; }
route_timeout() { sed -i "/long-pauses/s/'40 seconds'/'$2 seconds'/" "$1/$trials"; }
file_size() { sed -i "s/\['application\/zip'\]/&, maxMegabytes: $2/" "$1/$archive"; }
mkdir largest-limits
cp -r migrations program public src vendor largest-limits/
page_size largest-limits 1000
body_size largest-limits 50
route_timeout largest-limits 300
for fault in page-size body-size route-timeout; do
    mkdir "faults/$fault"
    cp -r faults/limit-text/program src "faults/$fault/"
done
page_size faults/page-size 1001
body_size faults/body-size 51
route_timeout faults/route-timeout 301
cp -r files largest-files
rm -r largest-files/faults
cp -r largest-files files/faults/file-size
mv largest-files files/largest-limits
file_size files/largest-limits 50
file_size files/faults/file-size 51

# The approval of the first one is no longer the one of its code. The second one has none.
rm -rf approvals/changed-code approvals/never-approved
cp -r approvals/approved-code approvals/changed-code
sed -i "s/'Hello'/'Good morning'/" approvals/changed-code/src/Greetings/Application/GetGreeting.php
cp -r approvals/approved-code approvals/never-approved
rm approvals/never-approved/approved.json
