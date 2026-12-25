import { FileInput } from '@mantine/core';
import { notifications } from '@mantine/notifications';
import { IconPaperclip } from '@tabler/icons-react';
import { useTranslation } from 'react-i18next';
import { useNavigate } from 'react-router-dom';
import { ATTACHMENT_ACCEPT } from '../api/attachments';
import { useUploadAttachments } from '../api/useUploadAttachments';

/** Files picked in a new expense form, uploaded once the expense is saved: see useFinishNewExpense. */
export function NewExpenseFilesInput({ value, onChange }: { value: File[]; onChange: (files: File[]) => void }) {
  const { t } = useTranslation();

  return (
    <FileInput
      multiple
      clearable
      accept={ATTACHMENT_ACCEPT}
      label={t('attachments.files')}
      description={t('attachments.filesHint')}
      placeholder={t('attachments.filesPlaceholder')}
      leftSection={<IconPaperclip size={16} />}
      value={value}
      onChange={onChange}
    />
  );
}

/**
 * Uploads the files of an expense just saved, then goes back to the list; to the expense's page
 * instead when some could not be uploaded, where they can be added again.
 */
export function useFinishNewExpense() {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const upload = useUploadAttachments();

  return async (expenseId: number, files: File[]) => {
    const uploaded = files.length > 0 ? await upload({ direction: 'expense', id: expenseId }, files) : 0;
    if (uploaded < files.length) {
      notifications.show({ color: 'yellow', message: t('attachments.addMissing') });
      navigate(`/expenses/${expenseId}`);
    } else {
      navigate('/expenses');
    }
  };
}
