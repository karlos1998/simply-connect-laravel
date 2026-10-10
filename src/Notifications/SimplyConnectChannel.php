<?php

namespace SimplyConnect\Laravel\Notifications;

use Illuminate\Notifications\Notification;
use SimplyConnect\Laravel\Data\CallQueueItem;
use SimplyConnect\Laravel\Data\SmsReceipt;
use SimplyConnect\Laravel\Exceptions\ValidationException;
use SimplyConnect\Laravel\SimplyConnectManager;

final class SimplyConnectChannel
{
    public function __construct(private readonly SimplyConnectManager $manager) {}

    public function send(object $notifiable, Notification $notification): SmsReceipt|CallQueueItem
    {
        if (! is_callable([$notification, 'toSimplyConnect'])) {
            throw new ValidationException(
                sprintf('Notification [%s] must define a toSimplyConnect() method.', $notification::class),
            );
        }

        $message = call_user_func([$notification, 'toSimplyConnect'], $notifiable);

        if (is_string($message)) {
            $message = SmsMessage::make($message);
        }

        if ($message instanceof CallMessage) {
            return $this->call($message, $notifiable, $notification);
        }

        if (! $message instanceof SmsMessage) {
            throw new ValidationException('toSimplyConnect() must return an SmsMessage, CallMessage or string.');
        }

        $recipient = $message->recipient ?? $this->route($notifiable, $notification);
        $pending = $this->manager->connection($message->connection)
            ->sms()
            ->to($recipient)
            ->text($message->content);

        if ($message->endpoint !== null) {
            $pending->via($message->endpoint);
        }

        if ($message->idempotencyKey !== null) {
            $pending->withIdempotencyKey($message->idempotencyKey);
        }

        return $pending->send();
    }

    private function call(CallMessage $message, object $notifiable, Notification $notification): CallQueueItem
    {
        $pending = $this->manager->connection($message->connection)
            ->call()
            ->to($message->recipient ?? $this->route($notifiable, $notification));

        if ($message->script !== null) {
            $pending->script($message->script);
        } elseif ($message->flowVersionId !== null) {
            $pending->flow($message->flowVersionId);
        }

        if ($message->endpoint !== null) {
            $pending->via($message->endpoint);
        }

        if ($message->scheduledFor !== null) {
            $pending->at($message->scheduledFor, $message->timeZone);
        }

        if ($message->intervalSeconds !== null) {
            $pending->interval($message->intervalSeconds);
        }

        if ($message->requestId !== null) {
            $pending->withRequestId($message->requestId);
        }

        return $pending->queue();
    }

    private function route(object $notifiable, Notification $notification): string
    {
        if (! is_callable([$notifiable, 'routeNotificationFor'])) {
            throw new ValidationException('The notifiable does not provide a Simply Connect phone number route.');
        }

        $route = call_user_func([$notifiable, 'routeNotificationFor'], 'simply-connect', $notification);

        if (! is_string($route) || trim($route) === '') {
            throw new ValidationException('The Simply Connect notification route must be a phone number.');
        }

        return $route;
    }
}
