<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\PositiveOrZero;

class ComptageType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // montant saisi en euros, stocké en centimes
        $builder->add('compte', MoneyType::class, [
            'label' => 'Montant compté dans le tiroir',
            'currency' => 'EUR',
            'divisor' => 100,
            'input' => 'integer',
            'constraints' => [
                new NotBlank(),
                new PositiveOrZero(),
            ],
        ]);
    }
}
