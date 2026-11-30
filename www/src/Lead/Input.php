<?php

namespace App\Lead;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class Input
{
    #[Assert\NotBlank(message: 'Укажите имя.')]
    #[Assert\Length(max: 255, maxMessage: 'Имя должно содержать не более 255 символов.')]
    public string $name;

    #[Assert\Regex(pattern: '/^7[0-9]{10}$/D', message: 'Введите российский номер из 11 цифр, начиная с 7 или 8.')]
    #[Assert\NotBlank(message: 'Укажите телефон.')]
    public string $phone;

    #[Assert\Email(message: 'Введите корректный email.')]
    #[Assert\NotBlank(message: 'Укажите email.')]
    #[Assert\Length(max: 254, maxMessage: 'Email слишком длинный.')]
    public string $email;

    public function __construct(string $name = '', string $phone = '', string $email = '', #[Assert\Length(max: 16777215, countUnit: Assert\Length::COUNT_BYTES, maxMessage: 'Сообщение слишком длинное.')] public string $message = '')
    {
        $this->name = trim($name);
        $this->email = trim($email);
        $digits = preg_replace('/[\s()-]+/u', '', trim($phone));
        $this->phone = preg_replace('/^(?:\+7|8)(?=[0-9]{10}$)/D', '7', $digits);
    }
}
