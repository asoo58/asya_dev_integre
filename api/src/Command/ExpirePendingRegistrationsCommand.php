<?php

namespace App\Command;

use App\Entity\Registration;
use App\Repository\RegistrationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:registrations:expire-pending', description: 'Annule les inscriptions en attente de paiement trop anciennes.')]
final class ExpirePendingRegistrationsCommand extends Command
{
    public function __construct(
        private readonly RegistrationRepository $registrations,
        private readonly EntityManagerInterface $em,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('minutes', null, InputOption::VALUE_REQUIRED, 'Délai d\'expiration en minutes', '30');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $minutes = max(1, (int) $input->getOption('minutes'));
        $before = new \DateTimeImmutable(sprintf('-%d minutes', $minutes));

        $expired = $this->registrations->createQueryBuilder('r')
            ->andWhere('r.status = :status')
            ->andWhere('r.createdAt < :before')
            ->setParameter('status', Registration::STATUS_PENDING_PAYMENT)
            ->setParameter('before', $before)
            ->getQuery()
            ->getResult();

        foreach ($expired as $registration) {
            $this->em->remove($registration);
        }

        $this->em->flush();
        $io->success(sprintf('%d inscription(s) pending_payment expirée(s) supprimée(s) (>%d min).', count($expired), $minutes));

        return Command::SUCCESS;
    }
}
