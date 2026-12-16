((): void => {
  class AdminPanelPreview {
    private readonly dateField: HTMLInputElement;
    private readonly timeField: HTMLInputElement;
    private readonly targetField: HTMLInputElement;
    private readonly toggleField: HTMLInputElement;

    /**
     * Initialize date and time fields of preview
     *
     * PHP / backend side always uses UTC timestamps (for generating time based previews and access time checks)
     * Date and Time fields are HTML5 input fields, combined they update the "targetfield" always containing a PHP
     * compatible (seconds-based) timestamp
     */
    constructor() {
      this.dateField = <HTMLInputElement>document.getElementById('preview_simulateDate-date-hr');
      this.timeField = <HTMLInputElement>document.getElementById('preview_simulateDate-time-hr');
      this.targetField = <HTMLInputElement>document.getElementById(this.dateField.dataset.bsTarget ?? '');
      this.toggleField = <HTMLInputElement>document.getElementById('typo3-adminPanel-simulate-date-toggle');

      if (this.targetField.value) {
        const initialDate = new Date(parseInt(this.targetField.value, 10) * 1000);
        // "valueAsDate" reads the UTC parts of a date, whereas the fields contain local time
        initialDate.setTime(initialDate.getTime() - initialDate.getTimezoneOffset() * 60 * 1000);
        this.dateField.valueAsDate = initialDate;
        this.timeField.valueAsDate = initialDate;
      }

      this.toggleField.addEventListener('change', this.toggleDisplay);
      this.dateField.addEventListener('change', this.updateDateField);
      this.timeField.addEventListener('change', this.updateDateField);
    }

    private readonly toggleDisplay = (): void => {
      const toggleVal = this.toggleField.checked;
      const groupElement = <HTMLDivElement>document.getElementById('typo3-adminPanel-preview_simulateDate');
      if (toggleVal) {
        groupElement.classList.remove('typo3-adminPanel-group-disable');
        this.dateField.disabled = false;
        this.timeField.disabled = false;
        this.updateDateField();
      } else {
        groupElement.classList.add('typo3-adminPanel-group-disable');
        this.dateField.disabled = true;
        this.timeField.disabled = true;
        this.targetField.value = '';
      }
    };

    private readonly updateDateField = (): void => {
      let dateVal = this.dateField.value;
      let timeVal = this.timeField.value;
      if (!dateVal && timeVal) {
        const tempDate = new Date();
        dateVal = tempDate.getFullYear() + '-' + (tempDate.getMonth() + 1) + '-' + tempDate.getDate();
      }
      if (dateVal && !timeVal) {
        timeVal = '00:00';
      }

      if (!dateVal && !timeVal) {
        this.targetField.value = '';
      } else {
        const stringDate = dateVal + ' ' + timeVal;
        const date = new Date(stringDate);

        this.targetField.value = (date.valueOf() / 1000).toString();
      }
    };
  }

  window.addEventListener(
    'load',
    () => new AdminPanelPreview(),
    false,
  );
})();
