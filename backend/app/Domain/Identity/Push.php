<?php

namespace App\Domain\Identity;

use App\Domain\Identity\Models\User;
use App\Domain\Identity\Notifications\Alert;
use App\Domain\Tenancy\CurrentOrganization;
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

/**
 * Alerts on the phone (web push). Every bell notification is also pushed to the person's phones (AppServiceProvider),
 * so GPS, document and service reminders reach the phone too. Needs VAPID_PUBLIC_KEY / VAPID_PRIVATE_KEY.
 */
class Push
{
    /** Tell everyone in the current organisation who may act on it, except the person who caused it. */
    public static function office(string $permission, string $title, string $text, string $url, ?User $except = null): void
    {
        $organization = app(CurrentOrganization::class)->get();
        if (! $organization) {
            return;
        }
        $organization->users()->wherePivot('status', 'active')->get()
            ->filter(fn (User $user) => $user->id !== $except?->id && $user->unsetRelation('roles')->unsetRelation('permissions')->can($permission))
            ->each(fn (User $user) => $user->notify(new Alert($organization->id, $title, $text, $url)));
    }

    public static function send(User $user, DatabaseNotification $notification): void
    {
        $subscriptions = DB::table('push_subscriptions')->where('user_id', $user->id)->get();
        $keys = config('services.webpush');
        if ($subscriptions->isEmpty() || ! $keys['public_key'] || ! $keys['private_key']) {
            return;
        }

        $factory = new HttpFactory;
        $push = new WebPush(['VAPID' => ['subject' => config('app.url'), 'publicKey' => $keys['public_key'], 'privateKey' => $keys['private_key']]],
            [], new Client(['timeout' => 10]), $factory, $factory);
        $payload = (string) json_encode(self::payload($notification));
        foreach ($subscriptions as $row) {
            $push->queueNotification(Subscription::create(['endpoint' => $row->endpoint, 'publicKey' => $row->public_key,
                'authToken' => $row->auth_token, 'contentEncoding' => 'aes128gcm']), $payload);
        }
        foreach ($push->flush() as $report) {
            if ($report->isSubscriptionExpired()) {   // the app was removed or alerts turned off on that phone
                DB::table('push_subscriptions')->where('endpoint', $report->getEndpoint())->delete();
            }
        }
    }

    /** @return array{title: string, body: string, url: string, tag: string} */
    public static function payload(DatabaseNotification $notification): array
    {
        $data = $notification->data;

        // shortcut: opening marks it read but 404s if the phone is signed in to another of the person's organisations; fine while users have one.
        return ['title' => $data['title'] ?? 'MOVO', 'body' => (string) ($data['items'][0]['text'] ?? ''),
            'url' => route('notifications.open', $notification->id), 'tag' => $notification->id];
    }
}
