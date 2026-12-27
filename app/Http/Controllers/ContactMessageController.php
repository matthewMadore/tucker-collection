<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\ContactMessage;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The admins' inbox for the public contact form, newest first. Opening the
 * page marks what's on it as read; the page shows which ones were new.
 */
final class ContactMessageController extends Controller
{
    public function index(): Response
    {
        $messages = ContactMessage::with('artPiece')
            ->latest()
            ->orderByDesc('id')
            ->paginate(20);

        // Before through(), which replaces the models with page data.
        $unreadIds = $messages->getCollection()->whereNull('read_at')->modelKeys();

        $messages->through(fn (ContactMessage $message) => [
            'id' => $message->id,
            'name' => $message->name,
            'email' => $message->email,
            'topic' => $message->topic->label(),
            'message' => $message->message,
            'piece' => $message->artPiece === null ? null : ['id' => $message->artPiece->id, 'name' => $message->artPiece->name],
            'sent_at' => $message->created_at?->toIso8601String(),
            'is_new' => $message->read_at === null,
        ]);

        ContactMessage::whereKey($unreadIds)->update(['read_at' => now()]);

        return Inertia::render('messages/Index', ['messages' => $messages]);
    }
}
