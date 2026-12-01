<?php

namespace App\Http\Controllers;

use App\Chat\StartAnswer;
use App\Http\Requests\AskQuestionRequest;
use App\Models\Conversation;
use App\Models\Subject;
use Illuminate\Http\RedirectResponse;

class MessageController extends Controller
{
    /**
     * A follow-up question in an existing conversation.
     */
    public function store(AskQuestionRequest $request, Subject $subject, Conversation $conversation): RedirectResponse
    {
        StartAnswer::for($conversation, $request->question());

        return to_route('subjects.conversations.show', [$subject, $conversation]);
    }
}
