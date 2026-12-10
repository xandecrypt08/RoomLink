<?php

namespace App\Notifications;

use App\Models\RoomSession;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Tells a faculty member that their class was logged as not started and its
 * room released.
 */
class ClassNotStarted extends Notification
{
    use Queueable;

    public function __construct(public RoomSession $roomSession) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array{room_session_id: int, class_session_id: int|null, message: string}
     */
    public function toArray(object $notifiable): array
    {
        $session = $this->roomSession->loadMissing(['room', 'classSession.subject']);
        $room = $session->room->room_name;

        return [
            'room_session_id' => $session->id,
            'class_session_id' => $session->class_session_id,
            'message' => "Your {$session->missed_start_at->format('g:i A')} class {$session->classSession?->subject?->subject_code} in {$room} was marked as not started because no session was started in time. {$room} is now free for others. If you are only late, you can still scan its QR code and start while it is free.",
        ];
    }
}
