<?php

declare(strict_types=1);

namespace AsimCreative\ActivityTimeline;

use AsimCreative\ActivityTimeline\Models\Activity;
use Illuminate\Database\Eloquent\Model;

/**
 * Fluent builder for a manual entry:
 *
 *     activity('billing')
 *         ->on($invoice)
 *         ->by($user)
 *         ->event('sent')
 *         ->withProperties(['to' => 'client@example.com'])
 *         ->log('Invoice sent to the client');
 */
final class PendingActivity
{
    private ?Model $subject = null;

    private ?Model $causer = null;

    private bool $causerGiven = false;

    private string $event = 'custom';

    /** @var array<string, mixed> */
    private array $properties = [];

    public function __construct(
        private readonly ActivityLogger $logger,
        private string $logName,
    ) {}

    public function inLog(string $logName): self
    {
        $this->logName = $logName;

        return $this;
    }

    /**
     * The model the entry is about.
     */
    public function on(?Model $subject): self
    {
        $this->subject = $subject;

        return $this;
    }

    /**
     * Who caused it. Pass null to record it as a system action even when a
     * user is signed in. Without this call the signed-in user is used.
     */
    public function by(?Model $causer): self
    {
        $this->causer = $causer;
        $this->causerGiven = true;

        return $this;
    }

    public function event(string $event): self
    {
        $this->event = $event;

        return $this;
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    public function withProperties(array $properties): self
    {
        $this->properties = array_replace($this->properties, $properties);

        return $this;
    }

    public function withProperty(string $key, mixed $value): self
    {
        $this->properties[$key] = $value;

        return $this;
    }

    /**
     * Store attribute values the same way model events do, so the entry
     * shows a before/after table.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $old
     */
    public function withChanges(array $attributes, array $old = []): self
    {
        $this->properties['attributes'] = $attributes;

        if ($old !== []) {
            $this->properties['old'] = $old;
        }

        return $this;
    }

    /**
     * Save the entry. Returns null when logging is disabled.
     */
    public function log(?string $description = null): ?Activity
    {
        return $this->logger->write(
            event: $this->event,
            logName: $this->logName,
            description: $description,
            subject: $this->subject,
            causer: $this->causerGiven ? $this->causer : $this->logger->resolveCauser(),
            properties: $this->properties,
        );
    }
}
