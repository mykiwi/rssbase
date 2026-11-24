<?php

declare(strict_types=1);

namespace App\Worker;

use Doctrine\ORM\Mapping as ORM;
use Zenstruck\Messenger\Monitor\History\Model\ProcessedMessage as MonitoredMessage;

/**
 * A message that a worker of Messenger handled, as zenstruck/messenger-monitor-bundle keeps it for its dashboard
 * (/admin/messenger): its class, its transport, its times and its result. Not its content: the import of Skyreader
 * holds the tokens of an account. It lives in the database of the workers, with the queue.
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table('processed_messages')]
class ProcessedMessage extends MonitoredMessage
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[\Override]
    public function id(): ?int
    {
        return $this->id;
    }
}
