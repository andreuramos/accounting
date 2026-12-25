import { notifications } from '@mantine/notifications';
import { useTranslation } from 'react-i18next';
import { type AttachedTo, ATTACHMENT_MAX_BYTES, uploadAttachment } from './attachments';

/**
 * Uploads files to an income or an expense one by one, says which could not be uploaded and why,
 * and resolves to how many were. A file over the size limit is not even sent.
 */
export function useUploadAttachments() {
  const { t } = useTranslation();

  return async (transaction: AttachedTo, files: File[]): Promise<number> => {
    let uploaded = 0;
    for (const file of files) {
      if (file.size > ATTACHMENT_MAX_BYTES) {
        notifications.show({ color: 'red', message: t('attachments.tooLarge', { name: file.name }) });
        continue;
      }
      try {
        await uploadAttachment(transaction, file);
        uploaded++;
      } catch (error) {
        notifications.show({
          color: 'red',
          message: t('attachments.uploadFailed', { name: file.name, message: (error as Error).message }),
        });
      }
    }
    return uploaded;
  };
}
