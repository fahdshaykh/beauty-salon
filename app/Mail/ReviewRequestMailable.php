<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class ReviewRequestMailable extends Mailable
{
    use Queueable, SerializesModels;

    public array $reviewData;
    public string $subjectText;
    public ?string $fromAddress;
    public ?string $fromName;

    public function __construct(
        array $reviewData,
        string $subjectText,
        ?string $fromAddress = null,
        ?string $fromName = null
    ) {
        $this->reviewData  = $reviewData;
        $this->subjectText = $subjectText;
        $this->fromAddress = $fromAddress;
        $this->fromName    = $fromName;
    }

    public function build()
    {
        $mail = $this->view('emails.review_request')
            ->subject($this->subjectText)
            ->with($this->reviewData);

        if (!empty($this->fromAddress)) {
            $mail->from($this->fromAddress, $this->fromName ?: $this->fromAddress);
        }

        return $mail;
    }
}
